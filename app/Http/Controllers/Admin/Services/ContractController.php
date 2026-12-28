<?php

namespace App\Http\Controllers\Admin\Services;

use App\Models\Contract;
use App\Models\ContractPeriod;
use App\Models\Document;
use App\Support\Finance;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContractController extends DeskController
{
    private function find(int $id): Contract
    {
        return Contract::visibleTo(auth()->user())->findOrFail($id);
    }

    public function index(Request $request)
    {
        Finance::catchUp();
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(config('work.contract_statuses')), 'overdue'])]]);
        $user = $request->user();
        $seen = fn () => Contract::visibleTo($user);
        $list = $seen()->with(['client:id,name', 'project:id,name', 'periods.document'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('title', 'like', $this->like($v))->orWhere('website', 'like', $this->like($v))->orWhereHas('client', fn ($c) => $c->where('name', 'like', $this->like($v))->orWhere('company', 'like', $this->like($v)))))
            ->when($f['status'] ?? null, fn ($q, $v) => $v === 'overdue' ? $q->whereHas('periods.document', fn ($d) => $d->whereIn('status', Document::OPEN)->whereDate('due_date', '<', today())) : $q->where('status', $v))
            ->orderByRaw("case status when 'active' then 0 when 'paused' then 1 when 'draft' then 2 else 3 end")->orderBy('title')->paginate(25)->withQueryString();
        $open = Document::whereIn('status', Document::OPEN)->whereIn('id', ContractPeriod::whereIn('contract_id', $seen()->select('contracts.id'))->select('document_id'));

        return view('admin.desk.contracts', [
            'contracts' => $list, 'filters' => $f, 'sensitive' => $user->allowed('contracts.sensitive'),
            'active' => $seen()->where('status', 'active')->count(), 'ending' => $seen()->where('status', 'active')->whereBetween('end_date', [today()->toDateString(), today()->addDays(30)->toDateString().' 23:59:59'])->count(),
            'open' => (clone $open)->groupBy('currency')->selectRaw('currency, sum(total + adjusted - received) as amount')->toBase()->pluck('amount', 'currency'),
            'late' => (clone $open)->whereDate('due_date', '<', today())->groupBy('currency')->selectRaw('currency, sum(total + adjusted - received) as amount')->toBase()->pluck('amount', 'currency'),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->allowed('contracts.sensitive'), 403);
        $contract = new Contract(['client_id' => $request->integer('client') ?: null, 'project_id' => $request->integer('project') ?: null, 'start_date' => today(), 'bill_from' => today()]);

        return view('admin.desk.contract-form', ['contract' => $contract] + $this->lists($contract));
    }

    public function edit(int $contract)
    {
        abort_unless(auth()->user()->allowed('contracts.sensitive'), 403);
        $contract = $this->find($contract);

        return view('admin.desk.contract-form', ['contract' => $contract] + $this->lists($contract));
    }

    private function data(Request $request, Contract $contract): array
    {
        abort_unless($request->user()->allowed('contracts.sensitive'), 403);
        $data = $request->validate([
            'title' => 'required|string|max:255', 'client_id' => 'required|integer', 'project_id' => 'nullable|integer', 'website' => 'nullable|string|max:255', 'scope' => 'nullable|string|max:5000',
            'currency' => ['required', Rule::in(config('documents.currencies'))], 'amount' => 'required|numeric|min:0.01|max:9999999999', 'tax' => 'nullable|numeric|min:0|max:100',
            'start_date' => 'required|date|after:2000-01-01', 'end_date' => 'nullable|date|after:start_date|before:2100-01-01', 'bill_from' => 'required|date|after_or_equal:start_date',
            'due_days' => 'required|integer|min:0|max:365', 'lead_days' => 'required|integer|min:0|max:60', 'invoicing' => ['required', Rule::in(array_keys(config('work.invoicing')))], 'notes' => 'nullable|string|max:5000',
        ] + $this->cycleRules(), ['client_id.required' => 'Choose the client.', 'bill_from.after_or_equal' => 'Billing cannot begin before the contract does.']);
        $data['tax'] ??= 0;
        if ($data['invoicing'] === 'issue' && $contract->invoicing !== 'issue' && ! $request->user()->allowed('invoice.create')) {
            $data['invoicing'] = 'draft'; // only someone who may create invoices can let them go out by themselves
        }

        return $this->link($request, $this->cycle($data), $contract);
    }

    public function store(Request $request)
    {
        $data = $this->data($request, new Contract);
        $draft = $request->input('status') === 'draft';
        $contract = Contract::create($data + ['status' => $draft ? 'draft' : 'active']);
        Maintenance::plan($contract);

        return redirect()->route('admin.contracts.show', $contract)->with('success', $contract->title.' was added.'.$this->billed($contract));
    }

    /** Periods that are already due get their invoice now instead of the next morning. */
    private function billed(Contract $contract): string
    {
        $n = Maintenance::billDue($contract);

        return $n ? ' '.$n.' '.($contract->invoicing === 'issue' ? ($n === 1 ? 'invoice was issued.' : 'invoices were issued.') : ($n === 1 ? 'draft invoice is ready to check.' : 'draft invoices are ready to check.')) : '';
    }

    public function show(int $contract)
    {
        Finance::catchUp();
        $user = auth()->user();
        $contract = $this->find($contract)->load(['client', 'project', 'files.uploader', 'periods.document']);

        return view('admin.desk.contract', ['contract' => $contract, 'sensitive' => $user->allowed('contracts.sensitive')]);
    }

    public function update(Request $request, int $contract)
    {
        $contract = $this->find($contract);
        Maintenance::change($contract, $this->data($request, $contract));

        return redirect()->route('admin.contracts.show', $contract)->with('success', 'Contract saved.'.$this->billed($contract));
    }

    public function status(Request $request, int $contract)
    {
        $contract = $this->find($contract);
        $to = $request->validate(['status' => 'required|in:active,paused,ended'])['status'];
        Maintenance::setStatus($contract, $to);

        return back()->with('success', $contract->title.' is now '.strtolower(config('work.contract_statuses')[$to]).'.'.$this->billed($contract));
    }

    /** Invoice one period now, leave it out, or bring it back. */
    public function bill(Request $request, int $contract, int $period)
    {
        $period = $this->find($contract)->periods()->findOrFail($period);
        $data = $request->validate(['do' => 'required|in:invoice,skip,restore', 'reason' => 'required_if:do,skip|nullable|string|max:200']);
        if ($data['do'] === 'invoice') {
            abort_unless($request->user()->allowed('invoice.create'), 403);
            $doc = Maintenance::bill($period);

            return back()->with('success', $doc->number.($doc->status === 'draft' ? ' was prepared as a draft. Check it, then issue it.' : ' was issued.'));
        }
        if ($period->document_id) {
            throw new \DomainException('This period already has an invoice.');
        }
        $period->update(['skipped' => $data['do'] === 'skip' ? $data['reason'] : null]);

        return back()->with('success', $data['do'] === 'skip' ? 'This period will not be billed.' : 'This period will be billed again.');
    }

    public function destroy(int $contract)
    {
        $contract = $this->find($contract);
        $contract->delete();

        return redirect()->route('admin.contracts.index')->with('success', $contract->title.' was deleted.');
    }
}
