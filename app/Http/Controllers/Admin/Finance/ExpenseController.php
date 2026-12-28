<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ComplianceItem;
use App\Models\Expense;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Approvals;
use App\Support\Finance;
use App\Support\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Expenses and team payments: the same steps, with separate permissions and pages. */
class ExpenseController extends Controller
{
    private function kind(Request $request): string
    {
        return $request->route('kind');
    }

    private function url(Expense $expense): string
    {
        return $expense->activityUrl();
    }

    private function find(Request $request): Expense
    {
        return Expense::where('kind', $this->kind($request))->findOrFail((int) $request->route('expense'));
    }

    public function index(Request $request)
    {
        Finance::catchUp();
        $kind = $this->kind($request);
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:owed,overdue,paid,draft,void,repeating', 'category' => 'nullable|integer', 'project' => 'nullable|integer', 'person' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $query = $this->filtered(Expense::where('kind', $kind), $f);
        $totals = (clone $query)->where('state', 'confirmed')->groupBy('currency')->selectRaw('currency, sum(amount - deduction) as amount, sum(paid) as paid')->toBase()->get();

        return view('admin.finance.expenses', [
            'kind' => $kind, 'filters' => $f, 'totals' => $totals,
            'expenses' => $query->with(['account.parent', 'vendor', 'user', 'project'])->latest('date')->latest('id')->paginate(30)->withQueryString(),
            'categories' => LedgerAccount::categories(), 'projects' => Project::orderBy('name')->get(['id', 'name']), 'people' => $kind === 'team' ? User::whereIn('id', Expense::where('kind', 'team')->select('user_id'))->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    private function filtered($query, array $f)
    {
        return $query->when($f['q'] ?? null, function ($q, $v) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('reference', 'like', $like)->orWhereHas('vendor', fn ($x) => $x->where('name', 'like', $like))->orWhereHas('user', fn ($x) => $x->where('name', 'like', $like)));
        })
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('account_id', $v)->orWhereHas('account', fn ($a) => $a->where('parent_id', $v))))
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))->when($f['person'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => match ($v) {
                'owed'      => $q->owed(),
                'overdue'   => $q->owed()->whereDate('due_date', '<', today()),
                'paid'      => $q->where('state', 'confirmed')->whereRaw('amount - deduction - paid <= 0.004'),
                'repeating' => $q->whereNotNull('repeat_every'),
                default     => $q->where('state', $v),
            });
    }

    public function payables(Request $request)
    {
        Finance::catchUp();
        $f = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:overdue']);
        $owed = Expense::readableBy($request->user())->owed();

        return view('admin.finance.payables', [
            'filters' => $f,
            'totals' => (clone $owed)->groupBy('currency')->selectRaw('currency, count(*) as n, sum(amount - deduction - paid) as open, sum(case when due_date < ? then amount - deduction - paid else 0 end) as late', [today()->toDateString()])->toBase()->get(),
            'expenses' => $this->filtered($owed, $f)->with(['vendor', 'user', 'project'])->orderByRaw('due_date is null')->orderBy('due_date')->paginate(30)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $kind = $this->kind($request);
        $item = $kind === 'expense' && $request->integer('compliance') && $request->user()->allowed('compliance.view') ? ComplianceItem::find($request->integer('compliance')) : null;
        $expense = new Expense(['kind' => $kind, 'date' => today(), 'project_id' => $request->integer('project') ?: null, 'user_id' => $kind === 'team' ? ($request->integer('person') ?: null) : null, 'vendor_id' => $request->integer('vendor') ?: $item?->vendor_id,
            'title' => $item?->title, 'compliance_item_id' => $item?->id, 'amount' => $item?->amount, 'currency' => $item?->currency ?? OverviewController::currencies()[0]]);

        return $this->form($expense);
    }

    public function edit(Request $request)
    {
        $expense = $this->find($request);
        if ($expense->state === 'void' || $expense->asset) {
            throw new \DomainException($expense->asset ? 'This is the purchase of an asset. Change it under Fixed assets.' : 'A cancelled expense cannot be changed.');
        }

        return $this->form($expense);
    }

    private function form(Expense $expense)
    {
        return view('admin.finance.expense-form', [
            'expense' => $expense, 'kind' => $expense->kind, 'categories' => LedgerAccount::categories(), 'vendors' => Vendor::where('status', 'active')->orWhere('id', $expense->vendor_id)->orderBy('name')->get(['id', 'name', 'business_name']),
            'people' => User::orderBy('name')->get(['id', 'name', 'designation', 'status'])->filter(fn ($u) => $u->status === 'active' || $u->id === $expense->user_id), 'projects' => Project::orderBy('name')->get(['id', 'name']), 'accounts' => IncomeController::accounts(),
            'advances' => $expense->kind === 'team' ? $this->advances() : [],
        ]);
    }

    /** Advances each person has not paid back yet. @return array<int, array<string, float>> */
    private function advances(?int $except = null): array
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')->where('a.key', 'team_advances')->whereNotNull('e.user_id')
            ->when($except, fn ($q) => $q->where(fn ($w) => $w->whereNull('e.expense_id')->orWhere('e.expense_id', '!=', $except)))
            ->groupBy('e.user_id', 'l.currency')->selectRaw('e.user_id as u, l.currency as c, sum(l.debit - l.credit) as open')->get()->filter(fn ($r) => $r->open > 0)->groupBy('u')->map(fn ($g) => $g->pluck('open', 'c')->map(fn ($v) => (float) $v)->all())->all();
    }

    private function data(Request $request, ?Expense $expense = null): array
    {
        $team = $this->kind($request) === 'team';
        $data = $request->validate([
            'title' => 'required|string|max:255', 'currency' => ['required', Rule::in(config('documents.currencies'))], 'amount' => 'required|numeric|min:0.01|max:9999999999', 'date' => 'required|date', 'due_date' => 'nullable|date|after_or_equal:date',
            'reference' => 'nullable|string|max:120', 'description' => 'nullable|string|max:5000', 'project_id' => 'nullable|exists:projects,id', 'state' => 'required|in:draft,confirmed',
            'repeat_every' => ['nullable', Rule::in(array_keys(config('finance.repeat')))], 'repeat_until' => 'nullable|date|after:date',
        ] + ($team ? [
            'user_id' => 'required|exists:users,id', 'pay_type' => ['required', Rule::in(array_keys(config('finance.pay_types')))], 'deduction' => 'nullable|numeric|min:0|lte:amount', 'deduction_type' => 'nullable|required_with:deduction|in:advance,other',
        ] : [
            'account_id' => ['required', Rule::in(LedgerAccount::categories()->pluck('id')->push($expense?->account_id)->filter())], 'vendor_id' => 'nullable|exists:vendors,id', 'compliance_item_id' => 'nullable|exists:compliance_items,id',
        ]), ['deduction.lte' => 'The deduction cannot be more than the amount.', 'user_id.required' => 'Choose the team member.', 'account_id.required' => 'Choose a category.']);
        if ($team) {
            $data['deduction'] ??= 0;
            $data['deduction_type'] = $data['deduction'] > 0 ? $data['deduction_type'] : null;
            $data['account_id'] = Ledger::account($data['pay_type'] === 'advance' ? 'team_advances' : 'team')->id;
            if ($data['pay_type'] === 'advance' && $data['deduction'] > 0) {
                throw ValidationException::withMessages(['deduction' => 'An advance has no deduction.']);
            }
            $open = $this->advances($expense?->id)[$data['user_id']][$data['currency']] ?? 0;
            if ($data['deduction_type'] === 'advance' && $data['deduction'] > $open + 0.004) {
                throw ValidationException::withMessages(['deduction' => 'This person has '.Finance::show($data['currency'], $open).' of advances left to pay back.']);
            }
        }
        if ($expense?->series_id) {
            unset($data['repeat_every'], $data['repeat_until']);
        }

        return $data;
    }

    public function store(Request $request)
    {
        $kind = $this->kind($request);
        $data = $this->data($request);
        $pay = $request->boolean('pay_now') ? $request->validate(['account_id_pay' => ['required', Rule::exists('ledger_accounts', 'id')->whereNotNull('kind')], 'account_amount' => 'nullable|numeric|min:0', 'method' => ['required', Rule::in(array_keys(config('finance.methods')))], 'request_key' => 'required|string|max:80'], ['account_id_pay.required' => 'Choose the account it was paid from.']) : null;
        if ($pay && $data['state'] === 'draft') {
            throw ValidationException::withMessages(['pay_now' => 'A draft cannot be paid. Confirm the expense, or save it without a payment.']);
        }
        if ($pay && $data['date'] > today()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'A payment cannot be dated in the future.']);
        }
        if ($pay && ! $request->user()->allowed(($kind === 'team' ? 'teampay' : 'expenses').'.edit')) {
            abort(403);
        }
        $key = $request->validate(['request_key' => 'required|string|max:80'])['request_key'];
        $message = null;
        // The key stops a double click from recording the same expense twice
        $expense = null;
        $fresh = \App\Support\BusinessEvent::once('expense-form:'.$key, function () use ($data, $kind, $pay, $request, $key, &$expense, &$message) {
            $expense = Expense::create($data + ['kind' => $kind]);
            if ($pay) {
                $message = $this->payout($request, $expense, ['account_id' => $pay['account_id_pay'], 'amount' => $expense->payable, 'account_amount' => $pay['account_amount'] ?? null, 'date' => $data['date'], 'method' => $pay['method'], 'request_key' => $key]);
            }
        });
        if (! $fresh) {
            return redirect()->route('admin.finance.'.($kind === 'team' ? 'team' : 'expenses').'.index')->with('success', 'This was already saved.');
        }

        return redirect($this->url($expense))->with('success', $expense->number.' saved.'.($message ? ' '.$message : ''));
    }

    public function show(Request $request)
    {
        $expense = $this->find($request)->load(['account.parent', 'vendor', 'user', 'project', 'creator', 'payments.account', 'files.uploader', 'complianceItem', 'asset']);

        return view('admin.finance.expense', ['expense' => $expense, 'accounts' => IncomeController::accounts(), 'series' => $expense->repeat_every || $expense->series_id ? Expense::where('series_id', $expense->series_id ?? $expense->id)->orWhere('id', $expense->series_id ?? $expense->id)->orderByDesc('date')->limit(12)->get() : collect()]);
    }

    public function update(Request $request)
    {
        $expense = $this->find($request);
        if ($expense->asset) {
            throw new \DomainException('This is the purchase of an asset. Change it under Fixed assets.');
        }
        $data = $this->data($request, $expense);
        if ($expense->state === 'confirmed' && $data['state'] === 'draft') {
            unset($data['state']); // once in the books it is cancelled, not turned back into a draft
        }
        $expense->update($data);

        return redirect($this->url($expense))->with('success', $expense->number.' saved.');
    }

    public function destroy(Request $request)
    {
        $expense = $this->find($request);
        $expense->delete();

        return redirect()->route('admin.finance.'.($expense->kind === 'team' ? 'team' : 'expenses').'.index')->with('success', 'Draft deleted.');
    }

    public function pay(Request $request)
    {
        $expense = $this->find($request);
        $data = $request->validate(IncomeController::paymentRules());
        if ($data['amount'] > $expense->balance + 0.004) {
            throw new \DomainException('Only '.Finance::show($expense->currency, $expense->balance).' is still open.');
        }

        return back()->with('success', $this->payout($request, $expense, $data));
    }

    private function payout(Request $request, Expense $expense, array $data): string
    {
        $account = LedgerAccount::money()->findOrFail($data['account_id']);

        return Approvals::run('payout', $expense, 'Payment of '.Finance::show($expense->currency, $data['amount']).' from '.$account->name.' for '.$expense->number, $data + ['by' => $request->user()->id], $data['notes'] ?? null);
    }

    /** Cancels one payment on the expense, or the whole expense when it has none. */
    public function void(Request $request)
    {
        $expense = $this->find($request);
        $data = $request->validate(['reason' => 'required|string|max:255', 'payment' => 'nullable|integer']);
        $record = ! empty($data['payment']) ? Payment::where('expense_id', $expense->id)->findOrFail($data['payment']) : $expense;
        if ($record->is($expense) && (float) $expense->paid > 0) {
            throw new \DomainException('Cancel the payments on this expense first.');
        }

        return back()->with('success', Approvals::run('void', $record, 'Cancel '.$record->number.' of '.Finance::show($expense->currency, $record->is($expense) ? $expense->payable : $record->amount), ['reason' => $data['reason']], $data['reason']));
    }
}
