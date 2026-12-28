<?php

namespace App\Http\Controllers\Admin\Team;

use App\Http\Controllers\Admin\Services\DeskController;
use App\Models\Bug;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Release;
use App\Models\Task;
use App\Support\Access;
use App\Support\Shipping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReleaseController extends DeskController
{
    private function find(int $id): Release
    {
        return Release::visibleTo(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(config('ops.release_statuses')), 'late'])], 'project' => 'nullable|integer']);
        $user = $request->user();
        $seen = fn () => Release::visibleTo($user);

        return view('admin.ops.releases', [
            'releases' => $seen()->with(['project:id,name', 'developer:id,name'])->withCount(['bugs', 'tasks'])
                ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('version', 'like', $this->like($v))->orWhere('name', 'like', $this->like($v))->orWhereHas('project', fn ($p) => $p->where('name', 'like', $this->like($v)))))
                ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $v === 'late' ? $q->whereIn('status', Release::PENDING)->whereDate('target_date', '<', today()) : $q->where('status', $v))
                ->orderByRaw("case when status in ('released', 'rolled_back') then 1 else 0 end")->orderByRaw('target_date is null')->orderBy('target_date')->latest('id')->paginate(25)->withQueryString(),
            'filters' => $f, 'projects' => Project::visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'pending' => $seen()->whereIn('status', Release::PENDING)->count(), 'testing' => $seen()->whereIn('status', ['ready_testing', 'testing'])->count(), 'ready' => $seen()->where('status', 'ready')->count(),
            'late' => $seen()->whereIn('status', Release::PENDING)->whereDate('target_date', '<', today())->count(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(new Release(['project_id' => $request->integer('project') ?: null]));
    }

    public function edit(int $release)
    {
        return $this->form($this->find($release));
    }

    private function form(Release $release)
    {
        return view('admin.ops.release-form', ['release' => $release, 'projects' => $this->lists($release)['projects'], 'team' => Access::team()]);
    }

    private function data(Request $request, Release $release): array
    {
        $data = $request->validate([
            'project_id' => 'required|integer', 'version' => ['required', 'string', 'max:40', 'regex:/^[\w.+\-]+$/', Rule::unique('releases')->where('project_id', $request->integer('project_id'))->ignore($release)], 'name' => 'nullable|string|max:255', 'description' => 'nullable|string|max:10000',
            'type' => ['required', Rule::in(array_keys(config('ops.release_types')))], 'developer_id' => ['nullable', Rule::in(Access::team()->pluck('id')->push($release->developer_id)->filter())], 'target_date' => 'nullable|date',
            'notes' => 'nullable|array:'.implode(',', array_keys(config('ops.release_notes'))), 'notes.*' => 'nullable|string|max:5000',
        ], ['project_id.required' => 'Choose the project.', 'version.regex' => 'Use letters, numbers, dots and dashes, for example 1.4.0.', 'version.unique' => 'This project already has that version.', 'developer_id.in' => 'Choose someone from the team.']);
        $data['notes'] = array_filter($data['notes'] ?? []) ?: null;
        if ($release->exists) {
            // The project stays, because bugs, tasks and deployments hang on it
            $data['project_id'] = $release->project_id;
            if ($data['version'] !== $release->version && $release->deployments()->where('environment', 'production')->whereNotIn('status', ['cancelled'])->exists()) {
                throw ValidationException::withMessages(['version' => 'This version was already sent to production, so its number stays.']);
            }
        }

        return $this->link($request, $data, $release);
    }

    public function store(Request $request)
    {
        $release = Release::create($this->data($request, new Release));

        return redirect()->route('admin.releases.show', $release)->with('success', $release->number.' was added.');
    }

    public function show(int $release)
    {
        $user = auth()->user();
        $release = $this->find($release)->load(['project:id,name', 'developer:id,name', 'deployments' => fn ($q) => $q->with(['person:id,name', 'approver:id,name', 'confirmer:id,name'])]);
        $edit = $user->allowed('releases.edit');

        return view('admin.ops.release', [
            'release' => $release, 'next' => Shipping::next($release), 'team' => Access::team(), 'edit' => $edit, 'locked' => in_array($release->status, ['deploying', 'released', 'rolled_back']),
            'bugs' => Bug::visibleTo($user)->where('release_id', $release->id)->with('assignee:id,name')->latest('id')->get(), 'hidden' => $release->bugs()->count(),
            'tasks' => Task::visibleTo($user)->whereIn('id', $release->tasks()->select('tasks.id'))->with('assignee:id,name')->get(),
            'moreBugs' => $edit ? Bug::visibleTo($user)->where('project_id', $release->project_id)->whereNull('release_id')->where('status', '!=', 'closed')->latest('id')->limit(200)->get() : collect(),
            'moreTasks' => $edit ? Task::visibleTo($user)->where('project_id', $release->project_id)->whereNotIn('id', $release->tasks()->select('tasks.id'))->latest('id')->limit(200)->get(['id', 'title']) : collect(),
            'openProduction' => $release->deployments->first(fn ($d) => $d->environment === 'production' && in_array($d->status, Deployment::OPEN)),
        ]);
    }

    public function update(Request $request, int $release)
    {
        $release = $this->find($release);
        $release->update($this->data($request, $release));

        return redirect()->route('admin.releases.show', $release)->with('success', 'Saved.');
    }

    public function move(Request $request, int $release)
    {
        $data = $request->validate(['to' => ['required', Rule::in(array_keys(config('ops.release_statuses')))]]);
        Shipping::move($release = $this->find($release), $data['to']);

        return back()->with('success', $release->version.' is now: '.strtolower(config('ops.release_statuses')[$release->status]).'.');
    }

    /** Puts a bug or task into the release, or takes it out. */
    public function attach(Request $request, int $release)
    {
        $release = $this->find($release);
        $data = $request->validate(['kind' => 'required|in:bug,task', 'id' => 'required|integer', 'remove' => 'nullable|boolean'], ['id.required' => 'Choose one from the list.']);
        if (in_array($release->status, ['deploying', 'released', 'rolled_back'])) {
            throw new \DomainException('What this version contains can no longer be changed.');
        }
        $record = ($data['kind'] === 'bug' ? Bug::class : Task::class)::visibleTo($request->user())->where('project_id', $release->project_id)->findOrFail($data['id']);
        DB::transaction(function () use ($release, $record, $data) {
            if ($record instanceof Task) {
                empty($data['remove']) ? $release->tasks()->syncWithoutDetaching([$record->id]) : $release->tasks()->detach($record->id);
            } elseif (empty($data['remove'])) {
                if (in_array($release->status, ['passed', 'ready']) && $record->is_open) {
                    throw new \DomainException('This release passed its tests, so only resolved bugs can be added.');
                }
                $record->update(['release_id' => $release->id]);
            } elseif ($record->release_id === $release->id) {
                $record->update(['release_id' => null, 'fixed_version' => $record->fixed_version === $release->version ? null : $record->fixed_version]);
            }
        });

        return back()->with('success', 'Saved.');
    }

    public function deploy(Request $request, int $release)
    {
        $data = $request->validate(['environment' => ['required', Rule::in(array_keys(config('ops.environments')))], 'person_id' => ['nullable', Rule::in(Access::team()->pluck('id'))], 'note' => 'nullable|string|max:500']);

        return back()->with('success', Shipping::plan($this->find($release), $data['environment'], isset($data['person_id']) ? (int) $data['person_id'] : null, $data['note'] ?? null));
    }

    private function deployment(int $release, int $deployment): Deployment
    {
        return $this->find($release)->deployments()->findOrFail($deployment);
    }

    public function start(int $release, int $deployment)
    {
        $d = $this->deployment($release, $deployment);
        abort_unless(Shipping::mayRun(auth()->user(), $d), 403);
        Shipping::start($d);

        return back()->with('success', $d->number.' has started. Record the result when it is done.');
    }

    public function finish(Request $request, int $release, int $deployment)
    {
        $d = $this->deployment($release, $deployment);
        $data = $request->validate(['result' => 'required|in:worked,failed', 'note' => 'required|string|max:500'], ['note.required' => $request->input('result') === 'worked' ? 'Say what you checked.' : 'Say what went wrong.']);
        if ($data['result'] === 'worked') {
            abort_unless(Shipping::mayConfirm(auth()->user(), $d), 403);
            $request->validate(['sure' => 'accepted'], ['sure.accepted' => 'Tick that you opened and checked it.']);
            Shipping::confirm($d, $data['note']);
        } else {
            abort_unless(Shipping::mayRun(auth()->user(), $d), 403);
            Shipping::fail($d, $data['note']);
        }

        return back()->with('success', $d->number.': '.strtolower($d->badge[0]).'.');
    }

    public function cancel(int $release, int $deployment)
    {
        $d = $this->deployment($release, $deployment);
        abort_unless(Shipping::mayRun(auth()->user(), $d) || $d->created_by === auth()->id(), 403);
        Shipping::cancel($d);

        return back()->with('success', $d->number.' was cancelled.');
    }

    public function back(Request $request, int $release, int $deployment)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        Shipping::rollBack($d = $this->deployment($release, $deployment), $data['reason']);

        return back()->with('success', $d->number.' is recorded as rolled back.');
    }

    public function destroy(int $release)
    {
        $release = $this->find($release);
        $release->delete();

        return redirect()->route('admin.releases.index')->with('success', $release->version.' was deleted.');
    }
}
