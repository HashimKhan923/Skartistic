<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Support\Access;
use App\Support\Approvals;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $user = $request->user();
        $query = $meta['model']::visibleTo($user);
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        if ($search !== '') {
            $columns = ['clients' => $user->allowed('clients.sensitive') ? ['name', 'company', 'email', 'phone'] : ['name', 'company'], 'projects' => ['name', 'description'], 'tasks' => ['title', 'notes']][$module];
            $query->where(fn ($q) => collect($columns)->each(fn ($column) => $q->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%')));
        }
        if ($status !== '' && $module !== 'clients') {
            $status === 'open' ? $query->whereNotIn('status', ['done', 'completed']) : $query->where('status', $status);
        }

        match ($module) {
            'clients'  => $query->withCount(['projects', 'documents'])->orderBy('name'),
            'projects' => $query->with('client')->withProgress()->orderByRaw("status = 'completed'")->orderByRaw('deadline is null')->orderBy('deadline'),
            'tasks'    => $query->when($request->query('mine'), fn ($q) => $q->where('assigned_to', $user->id))->with(['project', 'assignee:id,name'])->orderByRaw("status = 'done'")->orderByRaw('due_date is null')->orderBy('due_date'),
        };

        return view('admin.work.index', ['meta' => $meta, 'records' => $query->paginate(25)->withQueryString(), 'search' => $search, 'status' => $status]);
    }

    public function create(Request $request, string $module)
    {
        $meta = $this->module($module);
        $record = new $meta['model']($request->only(['client_id', 'project_id'] + ($module === 'clients' ? [2 => 'name', 3 => 'company', 4 => 'email', 5 => 'phone'] : [])));

        return $this->form($meta, $record);
    }

    public function store(Request $request, string $module)
    {
        $meta = $this->module($module);
        $data = $this->data($request, $module);
        if ($module === 'clients' && ! $request->boolean('keep_both') && $same = Client::duplicateOf($data)) {
            // Someone who cannot see the existing client is told only that one exists
            $visible = $same->isVisibleTo($request->user());
            $message = 'A client with this name or email already exists'.($visible ? ': '.$same->name.($same->company ? ' ('.$same->company.')' : '') : '').'.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'existing' => $visible ? $this->option($same) : null], 409);
            }

            return back()->withInput()->withErrors(['name' => $message])->with('duplicate', true);
        }
        $record = $meta['model']::create($data);
        $this->members($request, $record);

        return $request->expectsJson() && $module === 'clients'
            ? response()->json(['client' => $this->option($record)], 201)
            : redirect()->route($module === 'tasks' ? 'admin.work.index' : 'admin.work.edit', $module === 'tasks' ? $module : [$module, $record->id])->with('success', $meta['one'].' added.');
    }

    public function edit(string $module, int $id)
    {
        $meta = $this->module($module);

        return $this->form($meta, $meta['model']::visibleTo(auth()->user())->findOrFail($id));
    }

    public function update(Request $request, string $module, int $id)
    {
        $meta = $this->module($module);
        $record = $meta['model']::visibleTo($request->user())->findOrFail($id);
        $record->update($this->data($request, $module, $record));
        $this->members($request, $record);

        return redirect()->route('admin.work.index', $module)->with('success', $meta['one'].' saved.');
    }

    public function status(Request $request, string $module, int $id)
    {
        $meta = $this->module($module);
        abort_if($module === 'clients', 404);
        $data = $request->validate(['status' => 'required|in:'.implode(',', array_keys($meta['model']::STATUSES))]);
        $meta['model']::visibleTo($request->user())->findOrFail($id)->update($data);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', $meta['one'].' updated.');
    }

    public function destroy(string $module, int $id)
    {
        $meta = $this->module($module);
        $record = $meta['model']::visibleTo(auth()->user())->findOrFail($id);
        if ($module === 'tasks') {
            $record->delete();
        } else {
            $message = Approvals::run('delete', $record, 'Delete '.strtolower($meta['one']).' '.$record->name);
        }

        return redirect()->route('admin.work.index', $module)->with('success', $message ?? 'Task deleted.');
    }

    private function form(array $meta, $record)
    {
        $user = auth()->user();
        if ($record->exists && $meta['key'] === 'clients') {
            $record->load(['files.uploader', 'projects' => fn ($q) => $q->visibleTo($user)->latest('id'), 'documents' => fn ($q) => $q->visibleInAnyType($user)->latest('issue_date')]);
        } elseif ($record->exists && $meta['key'] === 'projects') {
            $record->load(['client', 'members:id,name,designation', 'files.uploader', 'tasks' => fn ($q) => $q->visibleTo($user)->with('assignee:id,name')->latest('id'), 'documents' => fn ($q) => $q->visibleInAnyType($user)->latest('issue_date')]);
        }

        return view('admin.work.form', [
            'readonly' => $record->exists && ! $user->allowed($meta['key'].'.edit'),
            'team'     => $meta['key'] !== 'clients' ? Access::team() : collect(),
            'meta'     => $meta,
            'record'   => $record,
            'clients'  => $meta['key'] === 'projects' ? Client::visibleTo($user)->orderBy('name')->get(['id', 'name', 'company']) : collect(),
            'projects' => $meta['key'] === 'tasks' ? Project::visibleTo($user)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** What the client picker needs. */
    private function option(Client $client): array
    {
        return $client->only(array_merge(['id', 'name', 'company'], auth()->user()->allowed('clients.sensitive') ? ['email', 'phone', 'address'] : []));
    }

    private function members(Request $request, $record): void
    {
        if ($record instanceof Project && $request->has('team_shown') && $request->user()->allowed('projects.assign')) {
            $ids = $request->validate(['members' => 'nullable|array', 'members.*' => [Rule::in(Access::team()->pluck('id'))]])['members'] ?? [];
            // People whose account is paused keep their place, although the form does not list them
            $keep = $record->members()->where('status', '!=', 'active')->pluck('users.id')->all();
            $changes = $record->members()->sync(array_merge($ids, $keep));
            if (array_filter($changes)) {
                \App\Support\Audit::record('assigned', $record, null, [], ['team' => $record->members()->pluck('name')->all()]);
            }
        }
    }

    private function data(Request $request, string $module, $record = null): array
    {
        $data = $request->validate(match ($module) {
            'clients' => [
                'name' => 'required|string|max:255', 'company' => 'nullable|string|max:255', 'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:50', 'address' => 'nullable|string|max:1000', 'notes' => 'nullable|string|max:5000',
            ],
            'projects' => [
                'name' => 'required|string|max:255', 'client_id' => 'nullable|exists:clients,id', 'status' => 'required|in:'.implode(',', array_keys(Project::STATUSES)),
                'start_date' => 'nullable|date', 'deadline' => 'nullable|date', 'description' => 'nullable|string|max:5000',
                'contract_value' => 'nullable|numeric|min:0|max:9999999999', 'contract_currency' => ['nullable', Rule::in(config('documents.currencies'))],
            ],
            'tasks' => [
                'title' => 'required|string|max:255', 'project_id' => 'nullable|exists:projects,id', 'status' => 'required|in:'.implode(',', array_keys(Task::STATUSES)),
                'priority' => 'required|in:'.implode(',', array_keys(Task::PRIORITIES)), 'due_date' => 'nullable|date', 'notes' => 'nullable|string|max:5000',
                'assigned_to' => ['nullable', Rule::in(Access::team()->pluck('id')->push($record?->assigned_to)->filter())],
            ],
        });

        // Fields a person cannot see or set stay as they are
        $user = $request->user();
        if ($module === 'clients' && $record && ! $user->allowed('clients.sensitive')) {
            $data = array_diff_key($data, array_flip(Client::SENSITIVE));
        }
        if ($module === 'projects' && ! $user->allowed('finance.view')) {
            unset($data['contract_value'], $data['contract_currency']);
        } elseif ($module === 'projects') {
            $data['contract_currency'] ??= $record?->contract_currency ?? 'PKR';
        }
        if ($module === 'tasks' && ! $user->allowed('tasks.assign')) {
            unset($data['assigned_to']);
        }
        foreach (['client_id' => Client::class, 'project_id' => Project::class] as $key => $model) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $changed = (int) $data[$key] !== (int) $record?->$key;
            if ($record?->$key && ! $model::visibleTo($user)->whereKey($record->$key)->exists()) {
                unset($data[$key]);
            } elseif ($changed && $data[$key] && ! $model::visibleTo($user)->whereKey($data[$key])->exists()) {
                throw ValidationException::withMessages([$key => 'Choose one from the list.']);
            }
        }

        return $data;
    }
}
