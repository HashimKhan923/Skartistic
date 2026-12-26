<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;

/** Clients, projects and tasks share one list and one form. */
class WorkController extends Controller
{
    private const MODULES = [
        'clients'  => ['model' => Client::class, 'one' => 'Client', 'many' => 'Clients', 'icon' => 'users', 'name' => 'name'],
        'projects' => ['model' => Project::class, 'one' => 'Project', 'many' => 'Projects', 'icon' => 'folder', 'name' => 'name'],
        'tasks'    => ['model' => Task::class, 'one' => 'Task', 'many' => 'Tasks', 'icon' => 'check-square', 'name' => 'title'],
    ];

    private function module(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404);

        return self::MODULES[$module] + ['key' => $module];
    }

    public function index(Request $request, string $module)
    {
        $meta = $this->module($module);
        $query = $meta['model']::query();
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        if ($search !== '') {
            $columns = ['clients' => ['name', 'company', 'email', 'phone'], 'projects' => ['name', 'description'], 'tasks' => ['title', 'notes']][$module];
            $query->where(fn ($q) => collect($columns)->each(fn ($column) => $q->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%')));
        }
        if ($status !== '' && $module !== 'clients') {
            $status === 'open' ? $query->whereNotIn('status', ['done', 'completed']) : $query->where('status', $status);
        }

        match ($module) {
            'clients'  => $query->withCount(['projects', 'documents'])->orderBy('name'),
            'projects' => $query->with('client')->withProgress()->orderByRaw("status = 'completed'")->orderByRaw('deadline is null')->orderBy('deadline'),
            'tasks'    => $query->with('project')->orderByRaw("status = 'done'")->orderByRaw('due_date is null')->orderBy('due_date'),
        };

        return view('admin.work.index', ['meta' => $meta, 'records' => $query->paginate(25)->withQueryString(), 'search' => $search, 'status' => $status]);
    }

    public function create(Request $request, string $module)
    {
        $meta = $this->module($module);
        $record = new $meta['model']($request->only(['client_id', 'project_id']));

        return $this->form($meta, $record);
    }

    public function store(Request $request, string $module)
    {
        $meta = $this->module($module);
        $meta['model']::create($this->data($request, $module));

        return redirect()->route('admin.work.index', $module)->with('success', $meta['one'].' added.');
    }

    public function edit(string $module, int $id)
    {
        $meta = $this->module($module);

        return $this->form($meta, $meta['model']::findOrFail($id));
    }

    public function update(Request $request, string $module, int $id)
    {
        $meta = $this->module($module);
        $meta['model']::findOrFail($id)->update($this->data($request, $module));

        return redirect()->route('admin.work.index', $module)->with('success', $meta['one'].' saved.');
    }

    public function status(Request $request, string $module, int $id)
    {
        $meta = $this->module($module);
        abort_if($module === 'clients', 404);
        $data = $request->validate(['status' => 'required|in:'.implode(',', array_keys($meta['model']::STATUSES))]);
        $meta['model']::findOrFail($id)->update($data);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', $meta['one'].' updated.');
    }

    public function destroy(string $module, int $id)
    {
        $meta = $this->module($module);
        $meta['model']::findOrFail($id)->delete();

        return redirect()->route('admin.work.index', $module)->with('success', $meta['one'].' deleted.');
    }

    private function form(array $meta, $record)
    {
        return view('admin.work.form', [
            'meta'     => $meta,
            'record'   => $record,
            'clients'  => $meta['key'] === 'projects' ? Client::orderBy('name')->get(['id', 'name', 'company']) : collect(),
            'projects' => $meta['key'] === 'tasks' ? Project::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    private function data(Request $request, string $module): array
    {
        return $request->validate(match ($module) {
            'clients' => [
                'name' => 'required|string|max:255', 'company' => 'nullable|string|max:255', 'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:50', 'address' => 'nullable|string|max:1000', 'notes' => 'nullable|string|max:5000',
            ],
            'projects' => [
                'name' => 'required|string|max:255', 'client_id' => 'nullable|exists:clients,id', 'status' => 'required|in:'.implode(',', array_keys(Project::STATUSES)),
                'start_date' => 'nullable|date', 'deadline' => 'nullable|date', 'description' => 'nullable|string|max:5000',
            ],
            'tasks' => [
                'title' => 'required|string|max:255', 'project_id' => 'nullable|exists:projects,id', 'status' => 'required|in:'.implode(',', array_keys(Task::STATUSES)),
                'priority' => 'required|in:'.implode(',', array_keys(Task::PRIORITIES)), 'due_date' => 'nullable|date', 'notes' => 'nullable|string|max:5000',
            ],
        });
    }
}
