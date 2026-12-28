<?php

namespace App\Http\Controllers\Admin\Services;

use App\Models\Engagement;
use App\Models\Expense;
use App\Http\Controllers\Admin\Finance\IncomeController;
use App\Support\Approvals;
use App\Support\Finance;
use App\Support\Outsourcing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EngagementController extends DeskController
{
    private function find(int $id): Engagement
    {
        return Engagement::visibleTo(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(config('work.engagement_statuses')), 'late'])], 'project' => 'nullable|integer', 'vendor' => 'nullable|integer']);
        $user = $request->user();
        $seen = fn () => Engagement::visibleTo($user);
        $list = $seen()->with(['project:id,name', 'vendor:id,name', 'expense.asset'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('title', 'like', $this->like($v))->orWhereHas('project', fn ($c) => $c->where('name', 'like', $this->like($v)))->orWhereHas('vendor', fn ($c) => $c->where('name', 'like', $this->like($v)))))
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))->when($f['vendor'] ?? null, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $v === 'late' ? $q->whereIn('status', Engagement::RUNNING)->whereDate('deadline', '<', today()) : $q->where('status', $v))
            ->orderByRaw("case status when 'review' then 0 when 'revision' then 1 when 'active' then 1 when 'planned' then 2 else 3 end")->orderByRaw('deadline is null')->orderBy('deadline')->latest('id')->paginate(25)->withQueryString();

        return view('admin.desk.engagements', [
            'engagements' => $list, 'filters' => $f, 'sensitive' => $user->allowed('engagements.sensitive'),
            'running' => $seen()->whereIn('status', Engagement::RUNNING)->count(), 'review' => $seen()->where('status', 'review')->count(), 'late' => $seen()->whereIn('status', Engagement::RUNNING)->whereDate('deadline', '<', today())->count(),
            'owed' => Expense::owed()->whereIn('engagement_id', $seen()->select('engagements.id'))->groupBy('currency')->selectRaw('currency, sum(amount - deduction - paid) as amount')->toBase()->pluck('amount', 'currency'),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(new Engagement(['project_id' => $request->integer('project') ?: null, 'vendor_id' => $request->integer('vendor') ?: null, 'start_date' => today()]));
    }

    public function edit(int $engagement)
    {
        return $this->form($this->find($engagement)->load('deliverables'));
    }

    private function form(Engagement $engagement)
    {
        if ($engagement->status === 'cancelled') {
            throw new \DomainException('Cancelled work cannot be changed.');
        }

        return view('admin.desk.engagement-form', ['engagement' => $engagement, 'sensitive' => auth()->user()->allowed('engagements.sensitive')] + $this->lists($engagement));
    }

    private function data(Request $request, Engagement $engagement): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'project_id' => 'required|integer', 'scope' => 'nullable|string|max:10000', 'currency' => ['nullable', Rule::in(config('documents.currencies'))], 'agreed_cost' => 'nullable|numeric|min:0|max:9999999999',
            'start_date' => 'required|date|after:2000-01-01', 'deadline' => 'nullable|date|after_or_equal:start_date', 'pay_by' => 'nullable|date|after_or_equal:start_date',
        ] + $this->vendorRules(true), ['project_id.required' => 'Choose the client project this work is for.', 'vendor_id.required_without' => 'Choose who does the work, or type a new name.']);
        if ($request->user()->allowed('engagements.sensitive')) {
            $data['agreed_cost'] ??= 0;
            $data['currency'] ??= 'PKR';
        } else {
            unset($data['agreed_cost'], $data['currency'], $data['pay_by']);
        }
        $data = $this->vendor($request, $data, $engagement, 'freelancer');
        if (empty($data['vendor_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['vendor_id' => 'Choose who does the work.']);
        }

        return $this->link($request, $data, $engagement);
    }

    public function store(Request $request)
    {
        $data = $this->data($request, new Engagement);
        $items = $request->validate(['deliverables' => 'nullable|string|max:5000'])['deliverables'] ?? '';
        $engagement = DB::transaction(function () use ($data, $items) {
            $engagement = Engagement::create($data);
            foreach (array_filter(array_map('trim', preg_split('/\R/', $items))) as $title) {
                $engagement->deliverables()->create(['title' => mb_substr($title, 0, 255)]);
            }

            return $engagement;
        });

        return redirect()->route('admin.engagements.show', $engagement)->with('success', $engagement->title.' was added. Confirm it once both sides agree.');
    }

    public function show(int $engagement)
    {
        $user = auth()->user();
        $engagement = $this->find($engagement)->load(['project.client', 'vendor', 'files.uploader', 'deliverables', 'updates.user:id,name', 'approver:id,name', 'expense.payments.account', 'expense.asset']);

        return view('admin.desk.engagement', ['engagement' => $engagement, 'sensitive' => $user->allowed('engagements.sensitive'), 'next' => Outsourcing::next($engagement), 'accounts' => $user->allowed('expenses.edit') ? IncomeController::accounts() : collect()]);
    }

    public function update(Request $request, int $engagement)
    {
        $engagement = $this->find($engagement);
        Outsourcing::change($engagement, $this->data($request, $engagement));

        return redirect()->route('admin.engagements.show', $engagement)->with('success', 'Saved.');
    }

    /** Confirm, send for review or ask for changes. */
    public function move(Request $request, int $engagement)
    {
        $data = $request->validate(['kind' => 'required|in:started,submitted,revision', 'note' => 'required_if:kind,revision|nullable|string|max:5000'], ['note.required_if' => 'Describe what has to change.']);
        Outsourcing::move($engagement = $this->find($engagement), $data['kind'], $data['note'] ?? null);

        return back()->with('success', $engagement->title.': '.strtolower(config('work.engagement_statuses')[$engagement->status]).'.');
    }

    /** Final approval, or taking it back. */
    public function approve(Request $request, int $engagement)
    {
        $data = $request->validate(['kind' => 'required|in:approved,reopened', 'note' => 'nullable|string|max:5000']);
        Outsourcing::move($engagement = $this->find($engagement), $data['kind'], $data['note'] ?? null);

        return back()->with('success', $data['kind'] === 'approved' ? $engagement->title.' has final approval.' : $engagement->title.' was reopened.');
    }

    public function progress(Request $request, int $engagement)
    {
        $data = $request->validate(['progress' => 'required|integer|min:0|max:100', 'note' => 'nullable|string|max:5000']);
        Outsourcing::progress($this->find($engagement), (int) $data['progress'], $data['note'] ?? null);

        return back()->with('success', 'Progress saved.');
    }

    /** Add, tick or remove one deliverable. */
    public function deliverable(Request $request, int $engagement)
    {
        $engagement = $this->find($engagement);
        $data = $request->validate(['do' => 'required|in:add,tick,remove', 'item' => 'required_unless:do,add|nullable|integer', 'title' => 'required_if:do,add|nullable|string|max:255', 'due_date' => 'nullable|date']);
        if ($engagement->status === 'cancelled') {
            throw new \DomainException('Cancelled work cannot be changed.');
        }
        if ($data['do'] === 'add') {
            $engagement->deliverables()->create(['title' => $data['title'], 'due_date' => $data['due_date'] ?? null]);
        } else {
            $item = $engagement->deliverables()->findOrFail($data['item']);
            $data['do'] === 'remove' ? $item->delete() : $item->update(['done_at' => $item->done_at ? null : now()]);
        }

        return back()->with('success', 'Deliverables saved.');
    }

    public function cancel(Request $request, int $engagement)
    {
        $engagement = $this->find($engagement);
        $data = $request->validate(['reason' => 'required|string|max:255', 'final' => 'nullable|numeric|min:0|max:9999999999']);
        if (! $engagement->expense) {
            Outsourcing::cancel($engagement, $data['reason']);

            return back()->with('success', $engagement->title.' was cancelled.');
        }
        // Dropping an agreed cost changes the books, so it follows the same approval as any cancelled expense
        $final = (float) ($request->user()->allowed('engagements.sensitive') ? $data['final'] ?? 0 : $engagement->expense->paid);

        return back()->with('success', Approvals::run('void', $engagement, 'Cancel outsourced work '.$engagement->title, ['reason' => $data['reason'], 'final' => $final], $data['reason']));
    }

    public function destroy(int $engagement)
    {
        $engagement = $this->find($engagement);
        $engagement->delete();

        return redirect()->route('admin.engagements.index')->with('success', $engagement->title.' was deleted.');
    }
}
