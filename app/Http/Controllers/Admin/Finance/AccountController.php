<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Project;
use App\Models\Reconciliation;
use App\Support\Approvals;
use App\Support\Finance;
use App\Support\Ledger;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Bank and cash accounts, categories, the ledger, transfers and manual entries. */
class AccountController extends Controller
{
    public function index()
    {
        Finance::catchUp();

        return view('admin.finance.accounts', [
            'accounts'   => LedgerAccount::money()->select('ledger_accounts.*')->withBalance()->orderByDesc('is_active')->orderBy('name')->get(),
            'categories' => LedgerAccount::with('parent')->whereIn('group', ['expense', 'income'])->orderBy('id')->get()->sortBy(fn ($a) => sprintf('%06d-%06d', $a->parent_id ?? $a->id, $a->parent_id ? $a->id : 0))->groupBy('group'),
            'system'     => LedgerAccount::whereNull('kind')->whereNotIn('group', ['expense', 'income'])->orderBy('id')->get(),
            'balances'   => DB::table('journal_lines')->join('ledger_accounts as a', 'a.id', '=', 'account_id')->whereNull('a.kind')->whereNotIn('a.group', ['expense', 'income'])
                ->groupBy('account_id', 'journal_lines.currency')->selectRaw('account_id, journal_lines.currency as currency, sum(debit - credit) as net')->get()->groupBy('account_id'),
        ]);
    }

    private function accountRules(): array
    {
        return ['name' => 'required|string|max:120', 'kind' => ['required', Rule::in(array_keys(config('finance.kinds')))], 'number' => 'nullable|string|max:60', 'opening_balance' => 'nullable|numeric|between:-9999999999,9999999999', 'opening_date' => 'nullable|required_unless:opening_balance,null,0|date|before_or_equal:today', 'notes' => 'nullable|string|max:2000'];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->accountRules() + ['currency' => ['required', Rule::in(config('documents.currencies'))]], ['opening_date.required_unless' => 'Enter the date of the opening balance.']);
        $account = LedgerAccount::create(['group' => 'asset', 'opening_balance' => $data['opening_balance'] ?? 0] + $data);

        return redirect()->route('admin.finance.accounts.show', $account)->with('success', $account->name.' was added.');
    }

    public function update(Request $request, LedgerAccount $account)
    {
        abort_unless($account->kind, 404);
        $data = $request->validate($this->accountRules(), ['opening_date.required_unless' => 'Enter the date of the opening balance.']);
        $account->update(['opening_balance' => $data['opening_balance'] ?? 0, 'is_active' => $request->boolean('is_active')] + $data);

        return back()->with('success', 'Account saved.');
    }

    public function show(Request $request, LedgerAccount $account)
    {
        abort_unless($account->kind, 404);
        $period = Period::from($request);
        $lines = JournalLine::with(['entry.client', 'entry.user'])->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->whereBetween('date', $period->range()))
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.entry_id')->orderBy('e.date')->orderBy('journal_lines.id')->select('journal_lines.*');
        $before = (float) JournalLine::where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('date', '<', $period->from->toDateString()))->sum(DB::raw('debit - credit'));
        $sums = (clone $lines)->reorder()->select([])->selectRaw('coalesce(sum(journal_lines.debit), 0) as d, coalesce(sum(journal_lines.credit), 0) as c')->toBase()->first();
        $page = (clone $lines)->paginate(50)->withQueryString();
        // The running balance has to include the pages before this one
        $skipped = $page->firstItem() > 1 ? DB::query()->fromSub((clone $lines)->limit($page->firstItem() - 1)->toBase(), 'x')->sum(DB::raw('debit - credit')) : 0;

        return view('admin.finance.account', [
            'account' => $account, 'period' => $period, 'lines' => $page, 'before' => $before, 'running' => $before + (float) $skipped,
            'in' => (float) $sums->d, 'out' => (float) $sums->c, 'balance' => (float) JournalLine::where('account_id', $account->id)->sum(DB::raw('debit - credit')),
            'checks' => Reconciliation::with('creator')->where('account_id', $account->id)->latest('statement_date')->latest('id')->limit(6)->get(),
        ]);
    }

    /* ── Reconciliation ── */

    public function reconcile(LedgerAccount $account)
    {
        abort_unless($account->kind, 404);

        return view('admin.finance.reconcile', [
            'account' => $account,
            'lines'   => JournalLine::with('entry')->where('account_id', $account->id)->whereNull('reconciliation_id')->join('journal_entries as e', 'e.id', '=', 'journal_lines.entry_id')->orderBy('e.date')->orderBy('journal_lines.id')->select('journal_lines.*')->get(),
            'start'   => (float) JournalLine::where('account_id', $account->id)->whereNotNull('reconciliation_id')->sum(DB::raw('debit - credit')),
        ]);
    }

    public function saveReconciliation(Request $request, LedgerAccount $account)
    {
        abort_unless($account->kind, 404);
        $data = $request->validate(['statement_date' => 'required|date|before_or_equal:today', 'statement_balance' => 'required|numeric', 'lines' => 'required|array', 'lines.*' => 'integer', 'notes' => 'nullable|string|max:255'], ['lines.required' => 'Tick the transactions that are on the statement.']);
        DB::transaction(function () use ($account, $data, $request) {
            LedgerAccount::whereKey($account->id)->lockForUpdate()->first();
            $lines = JournalLine::with('entry')->where('account_id', $account->id)->whereNull('reconciliation_id')->whereIn('id', $data['lines'])->get();
            if ($lines->count() !== count(array_unique($data['lines']))) {
                throw new \DomainException('Some of these transactions were already checked. Reload the page.');
            }
            if ($lines->contains(fn ($l) => $l->entry->date->gt($data['statement_date']))) {
                throw new \DomainException('A ticked transaction is later than the statement date.');
            }
            $start = JournalLine::where('account_id', $account->id)->whereNotNull('reconciliation_id')->sum(DB::raw('debit - credit'));
            $gap = Ledger::cents($data['statement_balance']) - Ledger::cents($start) - Ledger::cents($lines->sum(fn ($l) => $l->debit - $l->credit));
            if ($gap !== 0) {
                throw new \DomainException('The ticked transactions differ from the statement by '.Finance::show($account->currency, $gap / 100).'. Record what is missing first.');
            }
            $check = Reconciliation::create(['account_id' => $account->id, 'created_by' => $request->user()->id] + $data);
            JournalLine::whereIn('id', $lines->pluck('id'))->update(['reconciliation_id' => $check->id]);
        });

        return redirect()->route('admin.finance.accounts.show', $account)->with('success', 'The account matches the statement.');
    }

    public function undoReconciliation(Reconciliation $reconciliation)
    {
        if (Reconciliation::where('account_id', $reconciliation->account_id)->max('id') !== $reconciliation->id) {
            throw new \DomainException('Undo the latest reconciliation first.');
        }
        DB::transaction(function () use ($reconciliation) {
            JournalLine::where('reconciliation_id', $reconciliation->id)->update(['reconciliation_id' => null]);
            $reconciliation->delete();
        });

        return back()->with('success', 'Reconciliation undone. The transactions can be checked again.');
    }

    /* ── Categories ── */

    public function storeCategory(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'group' => 'required|in:expense,income', 'parent_id' => ['nullable', Rule::exists('ledger_accounts', 'id')->where('group', $request->input('group'))->whereNull('parent_id')->whereNull('kind')]]);
        LedgerAccount::create($data);

        return back()->with('success', 'Category added.');
    }

    public function updateCategory(Request $request, LedgerAccount $account)
    {
        abort_unless(in_array($account->group, ['expense', 'income']) && ! $account->key, 403);
        $account->update($request->validate(['name' => 'required|string|max:120']) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Category saved.');
    }

    /* ── Ledger ── */

    public function ledger(Request $request)
    {
        Finance::catchUp();
        $period = Period::from($request, 'year');
        $f = $request->validate(['q' => 'nullable|string|max:100', 'type' => ['nullable', Rule::in(array_keys(config('finance.types')))], 'account' => 'nullable|integer', 'client' => 'nullable|integer', 'project' => 'nullable|integer']);
        $entries = JournalEntry::readableBy($request->user())->with(['lines.account', 'reversal', 'client', 'project', 'vendor', 'user'])->whereBetween('date', $period->range())
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('description', 'like', $like)->orWhere('reference', 'like', $like)->orWhere('notes', 'like', $like)->when(preg_match('/^TXN-0*(\d+)$/i', trim($v), $m), fn ($n) => $n->orWhere('id', $m[1])));
            })
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['account'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('account_id', $v)))
            ->when($f['client'] ?? null, fn ($q, $v) => $q->where('client_id', $v))
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->latest('date')->latest('id')->paginate(40)->withQueryString();

        return view('admin.finance.ledger', [
            'entries' => $entries, 'period' => $period, 'filters' => $f,
            'accounts' => LedgerAccount::with('parent')->orderByRaw('kind is null')->orderBy('name')->get(),
            'clients' => Client::orderBy('name')->get(['id', 'name']), 'projects' => Project::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function entry(Request $request, int $entry)
    {
        $entry = JournalEntry::readableBy($request->user())->with(['lines.account.parent', 'reversal', 'reverses', 'client', 'project', 'vendor', 'user', 'creator', 'document', 'expense', 'payment'])->findOrFail($entry);

        return view('admin.finance.entry', ['entry' => $entry]);
    }

    public function reverse(Request $request, int $entry)
    {
        $entry = JournalEntry::readableBy($request->user())->findOrFail($entry);
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        return back()->with('success', Approvals::run('void', $entry, 'Reverse '.$entry->number.' ('.$entry->description.')', ['reason' => $reason], $reason));
    }

    public function transferForm()
    {
        return view('admin.finance.transfer', ['accounts' => LedgerAccount::money()->where('is_active', true)->orderBy('name')->get()]);
    }

    public function transfer(Request $request)
    {
        $money = Rule::exists('ledger_accounts', 'id')->whereNotNull('kind');
        $data = $request->validate(['from' => ['required', $money], 'to' => ['required', 'different:from', $money], 'amount' => 'required|numeric|min:0.01|max:9999999999', 'arrives' => 'nullable|numeric|min:0', 'fee' => 'nullable|numeric|min:0', 'date' => 'required|date|before_or_equal:today', 'method' => ['nullable', Rule::in(array_keys(config('finance.methods')))], 'reference' => 'nullable|string|max:120', 'notes' => 'nullable|string|max:2000', 'request_key' => 'required|string|max:80'], ['to.different' => 'Choose two different accounts.']);
        if (! JournalEntry::where('event_key', 'transfer:'.$data['request_key'])->exists()) {
            Finance::transfer($data);
        }

        return redirect()->route('admin.finance.accounts.index')->with('success', 'Transfer recorded.');
    }

    public function journalForm()
    {
        return view('admin.finance.journal', [
            'accounts' => LedgerAccount::with('parent')->where('is_active', true)->where(fn ($q) => $q->whereNull('key')->orWhereNotIn('key', ['receivable', 'payable', 'team_payable', 'client_credit', 'fixed_assets', 'depreciation_total']))->orderByRaw('kind is null')->orderBy('group')->orderBy('name')->get(),
            'clients' => Client::orderBy('name')->get(['id', 'name']), 'projects' => Project::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function journal(Request $request)
    {
        // Receivables, payables and credit always belong to an invoice, expense or payment, so they are not open to manual entries
        $data = $request->validate([
            'type' => 'required|in:income,expense,tax,adjustment,other', 'date' => 'required|date|before_or_equal:today', 'description' => 'required|string|max:255', 'currency' => ['required', Rule::in(config('documents.currencies'))],
            'reference' => 'nullable|string|max:120', 'notes' => 'nullable|string|max:2000', 'client_id' => 'nullable|exists:clients,id', 'project_id' => 'nullable|exists:projects,id', 'request_key' => 'required|string|max:80',
            'lines' => 'required|array|min:2|max:20', 'lines.*.account_id' => ['required', Rule::in($this->journalForm()->getData()['accounts']->pluck('id'))], 'lines.*.debit' => 'nullable|numeric|min:0', 'lines.*.credit' => 'nullable|numeric|min:0',
        ], ['lines.*.account_id.required' => 'Choose an account on every line.']);
        if (JournalEntry::where('event_key', 'journal:'.$data['request_key'])->exists()) {
            return redirect()->route('admin.finance.ledger.index');
        }
        $data['lines'] = array_values(array_map(fn ($l) => ['account_id' => (int) $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0)], $data['lines']));
        $debit = array_sum(array_map(fn ($l) => Ledger::cents($l['debit']), $data['lines']));
        if (! $debit || $debit !== array_sum(array_map(fn ($l) => Ledger::cents($l['credit']), $data['lines']))) {
            throw new \DomainException('Debits and credits must be equal and above zero.');
        }
        $message = Approvals::run('journal', LedgerAccount::findOrFail($data['lines'][0]['account_id']), 'Manual entry "'.$data['description'].'" of '.Finance::show($data['currency'], $debit / 100), $data + ['by' => $request->user()->id], $data['notes'] ?? null);

        return redirect()->route('admin.finance.ledger.index')->with('success', $message);
    }
}
