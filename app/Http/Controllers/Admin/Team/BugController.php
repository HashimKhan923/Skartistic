<?php

namespace App\Http\Controllers\Admin\Team;

use App\Http\Controllers\Admin\Services\DeskController;
use App\Models\Bug;
use App\Models\Project;
use App\Models\Release;
use App\Support\Access;
use App\Support\Tracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BugController extends DeskController
{
    private function find(int $id): Bug
    {
        return Bug::visibleTo(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(config('ops.bug_statuses')), 'late', 'all'])], 'priority' => ['nullable', Rule::in(array_keys(config('ops.levels')))],
            'type' => ['nullable', Rule::in(array_keys(config('ops.bug_types')))], 'project' => 'nullable|string|max:20', 'person' => 'nullable|string|max:20',
        ]);
        $user = $request->user();
        $seen = fn () => Bug::visibleTo($user);
        $status = $f['status'] ?? null;
        $list = $seen()->with(['project:id,name', 'assignee:id,name'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('title', 'like', $this->like($v))->orWhere('description', 'like', $this->like($v))->when(preg_match('/^(?:bug-)?0*(\d+)$/i', trim($v), $m), fn ($n) => $n->orWhere('id', $m[1]))))
            ->when(! $status, fn ($q) => $q->whereIn('status', Bug::UNRESOLVED))
            ->when($status === 'late', fn ($q) => $q->whereIn('status', Bug::UNRESOLVED)->whereDate('target_date', '<', today()))
            ->when($status && ! in_array($status, ['late', 'all']), fn ($q) => $q->where('status', $status))
            ->when($f['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['project'] ?? null, fn ($q, $v) => $v === 'own' ? $q->whereNull('project_id') : $q->where('project_id', (int) $v))
            ->when($f['person'] ?? null, fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v === 'me' ? $user->id : (int) $v))
            ->orderByRaw("case when status in ('resolved', 'closed') then 1 else 0 end")->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")->orderByRaw('target_date is null')->orderBy('target_date')->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.ops.bugs', [
            'bugs' => $list, 'filters' => $f, 'projects' => Project::visibleTo($user)->orderBy('name')->get(['id', 'name']), 'team' => Access::team(),
            'open' => $seen()->whereIn('status', Bug::UNRESOLVED)->count(), 'critical' => $seen()->whereIn('status', Bug::UNRESOLVED)->where('priority', 'critical')->count(),
            'late' => $seen()->whereIn('status', Bug::UNRESOLVED)->whereDate('target_date', '<', today())->count(), 'mine' => $seen()->whereIn('status', Bug::UNRESOLVED)->where('assigned_to', $user->id)->count(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form((new Bug)->forceFill(['project_id' => $request->integer('project') ?: null, 'reported_on' => today()]));
    }

    public function edit(int $bug)
    {
        return $this->form($this->find($bug));
    }

    private function form(Bug $bug)
    {
        $user = auth()->user();

        return view('admin.ops.bug-form', [
            'bug' => $bug, 'projects' => $this->lists($bug)['projects'], 'team' => Access::team(),
            'versions' => Release::visibleTo($user)->with('project:id,name')->latest('id')->limit(200)->get(['id', 'project_id', 'version', 'status']),
        ]);
    }

    private function data(Request $request, Bug $bug): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'description' => 'nullable|string|max:10000', 'steps' => 'nullable|string|max:10000', 'project_id' => 'nullable|integer',
            'type' => ['required', Rule::in(array_keys(config('ops.bug_types')))], 'priority' => ['required', Rule::in(array_keys(config('ops.levels')))], 'severity' => ['required', Rule::in(array_keys(config('ops.levels')))],
            'reported_on' => 'required|date|before_or_equal:today', 'target_date' => 'nullable|date|after_or_equal:reported_on', 'affected_version' => 'nullable|string|max:40', 'fixed_version' => 'nullable|string|max:40',
        ]);

        return $this->link($request, $data, $bug);
    }

    public function store(Request $request)
    {
        $data = $this->data($request, new Bug);
        $person = $this->person($request);
        $bug = DB::transaction(function () use ($data, $person) {
            $bug = new Bug($data);
            $bug->reporter_id = auth()->id();
            $bug->save();
            Tracker::note($bug, 'Reported');
            $person && Tracker::assign($bug, $person);

            return $bug;
        });

        return redirect()->route('admin.bugs.show', $bug)->with('success', $bug->number.' was added.');
    }

    public function show(int $bug)
    {
        $user = auth()->user();
        $bug = $this->find($bug)->load(['project:id,name', 'reporter:id,name', 'assignee:id,name', 'release', 'files.uploader', 'updates.user:id,name']);

        return view('admin.ops.bug', [
            'bug' => $bug, 'next' => Tracker::next($bug), 'team' => Access::team(), 'similar' => $bug->repeat_of ? collect() : Tracker::similar($bug, $user),
            'original' => $bug->repeat_of ? Bug::visibleTo($user)->find($bug->repeat_of) : null, 'repeats' => Bug::visibleTo($user)->where('repeat_of', $bug->id)->latest('id')->get(),
            'releases' => $bug->project_id ? Release::visibleTo($user)->where('project_id', $bug->project_id)->whereIn('status', Release::PENDING)->latest('id')->get() : collect(),
            'canSeeRelease' => $bug->release && $bug->release->isVisibleTo($user),
        ]);
    }

    public function update(Request $request, int $bug)
    {
        $bug = $this->find($bug);
        $data = $this->data($request, $bug);
        // A release belongs to one project, so a bug that moves leaves it
        if ($bug->release_id && (int) ($data['project_id'] ?? 0) !== (int) $bug->project_id) {
            $data['release_id'] = null;
        }
        Tracker::change($bug, $data);

        return redirect()->route('admin.bugs.show', $bug)->with('success', 'Saved.');
    }

    public function move(Request $request, int $bug)
    {
        $data = $request->validate(['to' => ['required', Rule::in(array_keys(config('ops.bug_statuses')))], 'note' => 'nullable|string|max:5000', 'release_id' => 'nullable|integer']);
        $bug = $this->find($bug);
        $needs = ['resolved' => 'Write how it was solved.', 'reopened' => 'Say what is still wrong.', 'closed' => $bug->status === 'resolved' ? null : 'Say why it is closed without a fix.'][$data['to']] ?? null;
        if ($needs && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => $needs]);
        }
        if (! empty($data['release_id']) && ! Release::visibleTo($request->user())->where('project_id', $bug->project_id)->whereIn('status', Release::PENDING)->whereKey($data['release_id'])->exists()) {
            throw ValidationException::withMessages(['release_id' => 'Choose a release from the list.']);
        }
        Tracker::move($bug, $data['to'], $data['note'] ?? null, $data['release_id'] ?? null);

        return back()->with('success', $bug->number.' is now '.strtolower(config('ops.bug_statuses')[$bug->status]).'.');
    }

    public function assign(Request $request, int $bug)
    {
        Tracker::assign($bug = $this->find($bug), $this->person($request, $bug));

        return back()->with('success', $bug->assignee ? $bug->number.' is assigned to '.$bug->assignee->name.'.' : $bug->number.' has no developer now.');
    }

    private function person(Request $request, ?Bug $bug = null): ?int
    {
        if (! $request->user()->allowed('bugs.assign')) {
            return null;
        }
        $id = $request->validate(['assigned_to' => ['nullable', Rule::in(Access::team()->pluck('id')->push($bug?->assigned_to)->filter())]], ['assigned_to.in' => 'Choose someone from the team.'])['assigned_to'] ?? null;

        return $id ? (int) $id : null;
    }

    public function comment(Request $request, int $bug)
    {
        Tracker::note($this->find($bug), $request->validate(['body' => 'required|string|max:5000'])['body'], 'comment');

        return back()->with('success', 'Comment added.');
    }

    /** Marks this bug as the same problem as an earlier one, or takes that back. */
    public function repeat(Request $request, int $bug)
    {
        $bug = $this->find($bug);
        $id = $request->validate(['of' => 'nullable|integer'])['of'] ?? null;
        $first = null;
        if ($id) {
            $first = Bug::visibleTo($request->user())->find($id);
            // Point at the first report, never at another repeat
            $first = $first?->repeat_of ? Bug::find($first->repeat_of) : $first;
            if (! $first || $first->is($bug)) {
                throw ValidationException::withMessages(['of' => 'Choose another bug.']);
            }
        }
        DB::transaction(function () use ($bug, $id, $first) {
            $bug->update(['repeat_of' => $id ? $first->id : null]);
            if ($id) {
                Bug::where('repeat_of', $bug->id)->update(['repeat_of' => $first->id]);
            }
            Tracker::note($bug, $id ? 'Marked as a repeat of '.$first->number : 'No longer marked as a repeat');
        });

        return back()->with('success', 'Saved.');
    }

    public function destroy(int $bug)
    {
        $bug = $this->find($bug);
        $bug->delete();

        return redirect()->route('admin.bugs.index')->with('success', $bug->number.' was deleted.');
    }
}
