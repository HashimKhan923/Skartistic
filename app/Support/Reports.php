<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Expense;
use App\Models\InvoiceAdjustment;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Reconciliation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial reports, all worked out from the ledger and the records linked to it. Each report is a plain
 * table, so the page, the PDF and the Excel file always show the same figures. A row may carry a "style".
 */
class Reports
{
    public const LIST = [
        'profit-loss' => ['Profit and loss', 'Invoiced income minus costs, by category'],
        'cash-flow' => ['Cash flow', 'Money that actually came in and went out'],
        'income' => ['Income', 'Invoiced and received, by client'],
        'expenses' => ['Expenses', 'Every cost, with what is still owed'],
        'receivable' => ['Accounts receivable', 'Invoices clients still have to pay'],
        'payable' => ['Accounts payable', 'Bills the company still has to pay'],
        'projects' => ['Project profitability', 'Contract value, costs and profit per project'],
        'team' => ['Team payments', 'What each person earned and was paid'],
        'outsourcing' => ['Outsourcing costs', 'Freelancers and outside agencies'],
        'tax' => ['Tax summary', 'Sales tax, withholding tax and taxes paid'],
        'reconciliation' => ['Account reconciliation', 'Bank statements checked against the ledger'],
    ];

    public static function build(string $key, Period $period, string $currency, User $user): array
    {
        [$title] = self::LIST[$key];
        $report = match ($key) {
            'profit-loss' => self::profitLoss($period, $currency),
            'cash-flow' => self::cashFlow($period, $currency),
            'income' => self::income($period, $currency),
            'expenses' => self::expenses(Expense::readableBy($user), $period, $currency),
            'receivable' => self::receivable($currency),
            'payable' => self::payable(Expense::readableBy($user), $currency),
            'projects' => self::projects($currency),
            'team' => self::team($period, $currency),
            'outsourcing' => self::expenses(Expense::where('kind', 'expense')->whereHas('account', fn ($q) => $q->whereIn('key', ['freelancers', 'outsourcing'])->orWhereHas('parent', fn ($p) => $p->whereIn('key', ['freelancers', 'outsourcing']))), $period, $currency),
            'tax' => self::tax($period, $currency),
            'reconciliation' => self::reconciliation($currency),
        };

        return $report + ['key' => $key, 'title' => $title, 'currency' => $currency, 'when' => in_array($key, ['receivable', 'payable', 'projects', 'reconciliation']) ? 'As of '.today()->format('j M Y') : $period->label(), 'note' => null];
    }

    /** Ledger lines with their entry and account, for one currency and period. */
    private static function lines(string $currency, ?Period $period = null)
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.currency', $currency)->when($period, fn ($q) => $q->whereBetween('e.date', $period->range()));
    }

    /** @return Collection<int, object> name and amount per income or expense category, positive when normal */
    private static function byCategory(string $group, Period $period, string $currency): Collection
    {
        return self::lines($currency, $period)->leftJoin('ledger_accounts as p', 'p.id', '=', 'a.parent_id')->where('a.group', $group)
            ->groupBy('a.id', 'a.name', 'p.name')->selectRaw('a.name as name, p.name as parent, '.($group === 'income' ? 'sum(l.credit - l.debit)' : 'sum(l.debit - l.credit)').' as amount')
            ->get()->filter(fn ($r) => Ledger::cents($r->amount) !== 0)->sortByDesc('amount')->values();
    }

    /** The figures for the overview: invoiced (accrual) and cash are kept apart. */
    public static function totals(Period $period, string $currency): array
    {
        $group = fn (string $g) => (float) self::lines($currency, $period)->where('a.group', $g)->sum(DB::raw('l.debit - l.credit'));
        $invoiced = (float) self::lines($currency, $period)->where('a.key', 'receivable')->whereIn('e.type', ['invoice', 'credit_note', 'debit_note'])->sum(DB::raw('l.debit - l.credit'));
        $paid = fn (string $kind) => (float) Payment::where('kind', $kind)->whereNull('voided_at')->where('currency', $currency)->whereBetween('date', $period->range())->sum('amount');
        [$income, $expenses, $received, $out] = [-$group('income'), $group('expense'), $paid('receipt') - $paid('refund'), $paid('out')];

        return ['invoiced' => $invoiced, 'received' => $received, 'income' => $income, 'expenses' => $expenses, 'paid_out' => $out, 'estimated' => $income - $expenses, 'actual' => $received - $out];
    }

    /** Income, costs and cash per month, oldest first. */
    public static function months(string $currency, int $count = 12): array
    {
        $first = today()->startOfMonth()->subMonthsNoOverflow($count - 1);
        $period = new Period('custom', $first, today()->endOfMonth()->startOfDay());
        $rows = self::lines($currency, $period)->where(fn ($q) => $q->whereIn('a.group', ['income', 'expense'])->orWhereNotNull('a.kind'))
            ->groupBy('e.date', 'a.group', 'e.type')->select('e.date as date', 'a.group as grp', 'e.type as type')->selectRaw('sum(l.debit) as d, sum(l.credit) as c')->get();
        $months = [];
        for ($i = 0; $i < $count; $i++) {
            $m = $first->copy()->addMonthsNoOverflow($i);
            $months[$m->format('Y-m')] = ['label' => $m->format('M'), 'full' => $m->format('F Y'), 'income' => 0.0, 'expense' => 0.0, 'in' => 0.0, 'out' => 0.0];
        }
        foreach ($rows as $r) {
            $m = &$months[substr($r->date, 0, 7)];
            if ($r->grp === 'income') {
                $m['income'] += $r->c - $r->d;
            } elseif ($r->grp === 'expense') {
                $m['expense'] += $r->d - $r->c;
            } elseif (! in_array($r->type, ['transfer', 'opening'])) {
                $m['in'] += $r->d;
                $m['out'] += $r->c;
            }
            unset($m);
        }

        return array_values($months);
    }

    private static function profitLoss(Period $period, string $currency): array
    {
        $rows = [];
        $sum = ['income' => 0, 'expense' => 0];
        foreach (['income' => 'Income', 'expense' => 'Costs'] as $group => $label) {
            $rows[] = ['style' => 'head', 'cells' => [$label, null]];
            foreach (self::byCategory($group, $period, $currency) as $r) {
                $rows[] = [($r->parent ? $r->parent.' / ' : '').$r->name, (float) $r->amount];
                $sum[$group] += (float) $r->amount;
            }
            $rows[] = ['style' => 'total', 'cells' => ['Total '.strtolower($label), $sum[$group]]];
        }
        $rows[] = ['style' => 'grand', 'cells' => [$sum['income'] >= $sum['expense'] ? 'Net profit' : 'Net loss', $sum['income'] - $sum['expense']]];

        return ['cols' => [['Category', 'text'], ['Amount', 'money']], 'rows' => $rows, 'note' => 'Counts invoices when they are issued and costs when they are recorded, whether or not the money has moved. Sales tax is left out.'];
    }

    private static function cashFlow(Period $period, string $currency): array
    {
        $opening = (float) self::lines($currency)->whereNotNull('a.kind')->where('e.date', '<', $period->from->toDateString())->sum(DB::raw('l.debit - l.credit'));
        $moves = self::lines($currency, $period)->whereNotNull('a.kind')->groupBy('e.type')->selectRaw('e.type as type, sum(l.debit - l.credit) as net')->pluck('net', 'type')->map(fn ($v) => (float) $v);
        $rows = [['style' => 'head', 'cells' => ['Balance at the start', $opening]]];
        foreach (['Money in' => fn ($v) => $v > 0, 'Money out' => fn ($v) => $v < 0] as $label => $side) {
            $part = $moves->filter(fn ($v) => Ledger::cents($v) !== 0 && $side($v));
            $rows[] = ['style' => 'head', 'cells' => [$label, null]];
            foreach ($part as $type => $net) {
                $rows[] = [$type === 'transfer' ? 'Transfer fees and currency exchange' : config("finance.types.$type"), $net];
            }
            $rows[] = ['style' => 'total', 'cells' => ['Total '.strtolower($label), $part->sum()]];
        }
        $rows[] = ['style' => 'grand', 'cells' => ['Balance at the end', $opening + $moves->sum()]];

        return ['cols' => [['Movement', 'text'], ['Amount', 'money']], 'rows' => $rows, 'note' => 'Transfers between your own accounts cancel out and are not counted as income or costs.'];
    }

    private static function income(Period $period, string $currency): array
    {
        $rows = [];
        $add = function ($name, string $column, $amount) use (&$rows) {
            $rows[$name] ??= ['invoiced' => 0, 'notes' => 0, 'received' => 0, 'withheld' => 0, 'refunded' => 0];
            $rows[$name][$column] += (float) $amount;
        };
        foreach (Document::with('client:id,name')->where('type', 'invoice')->where('status', '!=', 'draft')->where('currency', $currency)->whereBetween('issue_date', $period->range())->get(['id', 'type', 'client_id', 'client_name', 'total']) as $d) {
            $add($d->client?->name ?? $d->client_name, 'invoiced', $d->total);
        }
        foreach (InvoiceAdjustment::with('document.client:id,name')->whereNull('voided_at')->whereHas('document', fn ($q) => $q->where('currency', $currency))->whereBetween('date', $period->range())->get() as $n) {
            $add($n->document->client?->name ?? $n->document->client_name, 'notes', $n->kind === 'debit' ? $n->amount : -$n->amount);
        }
        foreach (Payment::with(['client:id,name', 'allocations.document'])->whereIn('kind', ['receipt', 'refund'])->whereNull('voided_at')->where('currency', $currency)->whereBetween('date', $period->range())->get() as $p) {
            $name = $p->client?->name ?? $p->allocations->first()?->document?->client_name ?? 'No client';
            $add($name, $p->kind === 'receipt' ? 'received' : 'refunded', $p->amount);
            $add($name, 'withheld', $p->withheld);
        }
        ksort($rows);
        $other = self::lines($currency, $period)->where('a.key', 'other_income')->sum(DB::raw('l.credit - l.debit'));
        $out = array_map(fn ($name, $r) => [$name, ...array_values($r)], array_keys($rows), $rows);
        if ((float) $other) {
            $out[] = ['Other income, without an invoice', 0, 0, (float) $other, 0, 0];
        }

        return ['cols' => [['Client', 'text'], ['Invoiced', 'money'], ['Credit and debit notes', 'money'], ['Received', 'money'], ['Tax withheld', 'money'], ['Refunded', 'money']], 'rows' => self::withTotal($out, 5)];
    }

    private static function expenses($query, Period $period, string $currency): array
    {
        $rows = $query->with(['account.parent', 'vendor', 'user', 'project'])->where('state', 'confirmed')->where('currency', $currency)->whereBetween('date', $period->range())->orderBy('date')->orderBy('id')->get()
            ->map(fn ($e) => [$e->date->format('j M Y'), $e->number, $e->title, $e->account->label, $e->payee ?? '', $e->project?->name ?? '', $e->payable, (float) $e->paid, $e->balance])->all();

        return ['cols' => [['Date', 'text'], ['Number', 'text'], ['Title', 'text'], ['Category', 'text'], ['Paid to', 'text'], ['Project', 'text'], ['Amount', 'money'], ['Paid', 'money'], ['Still owed', 'money']], 'rows' => self::withTotal($rows, 3)];
    }

    private static function receivable(string $currency): array
    {
        $rows = Document::where('type', 'invoice')->whereIn('status', Document::OPEN)->where('currency', $currency)->orderByRaw('due_date is null')->orderBy('due_date')->get()
            ->map(fn ($d) => [$d->client_name, $d->number, $d->due_date?->format('j M Y') ?? '', $d->is_overdue ? (int) $d->due_date->diffInDays(today()) : 0, config('documents.types.invoice.statuses')[$d->status], (float) $d->total + (float) $d->adjusted, (float) $d->received, $d->balance])->all();

        return ['cols' => [['Client', 'text'], ['Invoice', 'text'], ['Due', 'text'], ['Days overdue', 'number'], ['Status', 'text'], ['Invoice amount', 'money'], ['Received', 'money'], ['Outstanding', 'money']], 'rows' => self::withTotal($rows, 3)];
    }

    private static function payable($query, string $currency): array
    {
        $rows = $query->owed()->with(['vendor', 'user', 'project'])->where('currency', $currency)->orderByRaw('due_date is null')->orderBy('due_date')->get()
            ->map(fn ($e) => [$e->payee ?? 'No payee', $e->number, $e->title, $e->project?->name ?? '', $e->due_date?->format('j M Y') ?? '', $e->status[0], $e->payable, (float) $e->paid, $e->balance])->all();

        return ['cols' => [['Payee', 'text'], ['Number', 'text'], ['For', 'text'], ['Project', 'text'], ['Due', 'text'], ['Status', 'text'], ['Agreed', 'money'], ['Paid', 'money'], ['Outstanding', 'money']], 'rows' => self::withTotal($rows, 3)];
    }

    private static function team(Period $period, string $currency): array
    {
        $rows = Expense::with('user')->where('kind', 'team')->where('state', 'confirmed')->where('currency', $currency)->whereBetween('date', $period->range())->orderBy('date')->orderBy('id')->get()
            ->map(fn ($e) => [$e->date->format('j M Y'), $e->number, $e->user?->name ?? '', config("finance.pay_types.$e->pay_type") ?? '', $e->title, (float) $e->amount, (float) $e->deduction, (float) $e->paid, $e->balance])->all();

        return ['cols' => [['Date', 'text'], ['Number', 'text'], ['Person', 'text'], ['Type', 'text'], ['For', 'text'], ['Amount', 'money'], ['Deducted', 'money'], ['Paid', 'money'], ['Still owed', 'money']], 'rows' => self::withTotal($rows, 4)];
    }

    private static function tax(Period $period, string $currency): array
    {
        $sum = fn (string $key, ?array $types = null, bool $in = true) => (float) self::lines($currency, $in ? $period : null)->when(! $in, fn ($q) => $q->where('e.date', '<=', $period->range()[1]))->where('a.key', $key)->when($types, fn ($q) => $q->whereIn('e.type', $types))->sum(DB::raw('l.credit - l.debit'));
        $rows = [
            ['style' => 'head', 'cells' => ['Sales tax', null]],
            ['Charged on invoices', $sum('sales_tax', ['invoice', 'debit_note'])],
            ['Taken back on credit notes', $sum('sales_tax', ['credit_note'])],
            ['Paid to the authority', $sum('sales_tax', ['tax'])],
            ['style' => 'total', 'cells' => ['Sales tax still payable at the end', $sum('sales_tax', null, false)]],
            ['style' => 'head', 'cells' => ['Withholding tax', null]],
            ['Deducted by clients in this period', -$sum('withholding')],
            ['style' => 'total', 'cells' => ['Deducted by clients so far, to claim', -$sum('withholding', null, false)]],
            ['style' => 'head', 'cells' => ['Other taxes and government fees', null]],
        ];
        $other = self::lines($currency, $period)->leftJoin('ledger_accounts as p', 'p.id', '=', 'a.parent_id')->where(fn ($q) => $q->whereIn('a.key', ['taxes', 'government'])->orWhereIn('p.key', ['taxes', 'government']))->groupBy('a.name')->selectRaw('a.name as name, sum(l.debit - l.credit) as amount')->get();
        foreach ($other as $r) {
            $rows[] = [$r->name, (float) $r->amount];
        }
        $rows[] = ['style' => 'total', 'cells' => ['Total', (float) $other->sum('amount')]];

        return ['cols' => [['Tax', 'text'], ['Amount', 'money']], 'rows' => $rows, 'note' => 'A summary of what is recorded here, not a tax calculation. Have your accountant review it before filing.'];
    }

    private static function reconciliation(string $currency): array
    {
        $rows = [];
        foreach (LedgerAccount::money()->withBalance()->where('currency', $currency)->orderBy('name')->get() as $account) {
            $last = Reconciliation::where('account_id', $account->id)->latest('statement_date')->latest('id')->first();
            $open = JournalLine::where('account_id', $account->id)->whereNull('reconciliation_id');
            $rows[] = [$account->name, $last?->statement_date->format('j M Y') ?? 'Never', $last ? (float) $last->statement_balance : null, (float) $account->balance, (clone $open)->count(), (float) (clone $open)->sum(DB::raw('debit - credit'))];
        }

        return ['cols' => [['Account', 'text'], ['Last checked to', 'text'], ['Statement balance', 'money'], ['Ledger balance now', 'money'], ['Transactions not checked', 'number'], ['Their total', 'money']], 'rows' => $rows];
    }

    private static function projects(string $currency): array
    {
        $rows = self::profitability()->filter(fn ($r) => $r['currency'] === $currency)
            ->map(fn ($r) => [$r['name'], $r['contract'], $r['invoiced'], $r['received'], $r['outstanding'], $r['team'], $r['outsourcing'], $r['other'], $r['costs'], $r['estimated'], $r['actual'], $r['margin'] === null ? '' : $r['margin'].'%'])->values()->all();
        $table = self::withTotal(array_map(fn ($r) => array_slice($r, 0, 11), $rows), 10);
        foreach ($table as $i => &$row) {
            isset($row['cells']) ? $row['cells'][] = '' : $row[] = $rows[$i][11];
        }

        return ['cols' => [['Project', 'text'], ['Contract', 'money'], ['Invoiced', 'money'], ['Received', 'money'], ['Outstanding', 'money'], ['Team', 'money'], ['Outsourcing', 'money'], ['Other costs', 'money'], ['Total costs', 'money'], ['Estimated profit', 'money'], ['Actual profit', 'money'], ['Margin', 'text']], 'rows' => $table,
            'note' => 'Estimated profit is the contract value minus all recorded costs. Actual profit is money received minus money paid out. Without a contract value, the accepted quotation or proposal is used, then the invoiced amount.'];
    }

    /** One row per project and currency. */
    public static function profitability(?int $only = null): Collection
    {
        $docs = Document::whereNotNull('project_id')->when($only, fn ($q) => $q->where('project_id', $only))->whereIn('type', ['invoice', 'quotation', 'proposal'])->get(['id', 'type', 'status', 'project_id', 'currency', 'total', 'received', 'adjusted']);
        $costs = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('ledger_accounts as p', 'p.id', '=', 'a.parent_id')
            ->where('a.group', 'expense')->whereNotNull('e.project_id')->when($only, fn ($q) => $q->where('e.project_id', $only))
            ->groupBy('e.project_id', 'l.currency', DB::raw('coalesce(p.key, a.key)'))->selectRaw("e.project_id as project_id, l.currency as currency, coalesce(p.key, a.key) as cat, sum(l.debit - l.credit) as amount")->get();
        $paid = Payment::whereNotNull('project_id')->when($only, fn ($q) => $q->where('project_id', $only))->whereNull('voided_at')->groupBy('project_id', 'currency', 'kind')->selectRaw('project_id, currency, kind, sum(amount) as amount')->toBase()->get();

        return Project::with('client:id,name')->when($only, fn ($q) => $q->whereKey($only))->orderBy('name')->get()->flatMap(function ($project) use ($docs, $costs, $paid) {
            [$d, $c, $p] = [$docs->where('project_id', $project->id), $costs->where('project_id', $project->id), $paid->where('project_id', $project->id)];
            $currencies = $d->where('type', 'invoice')->where('status', '!=', 'draft')->pluck('currency')->concat($c->pluck('currency'))->concat($p->pluck('currency'))->when($project->contract_value, fn ($all) => $all->push($project->contract_currency))->unique();

            return ($currencies->isEmpty() ? collect([$project->contract_currency]) : $currencies)->map(function ($currency) use ($project, $d, $c, $p) {
                $invoices = $d->where('type', 'invoice')->where('status', '!=', 'draft')->where('currency', $currency);
                $invoiced = (float) $invoices->sum('total') + (float) $invoices->sum('adjusted');
                $offer = (float) ($d->where('status', 'accepted')->where('currency', $currency)->sortBy(fn ($x) => $x->type === 'quotation' ? 0 : 1)->first()?->total ?? 0);
                $contract = $project->contract_value && $project->contract_currency === $currency ? (float) $project->contract_value : ($offer ?: $invoiced);
                $cost = $c->where('currency', $currency);
                $team = (float) $cost->where('cat', 'team')->sum('amount');
                $outside = (float) $cost->whereIn('cat', ['freelancers', 'outsourcing'])->sum('amount');
                $all = (float) $cost->sum('amount');
                $flow = fn ($kind) => (float) $p->where('currency', $currency)->where('kind', $kind)->sum('amount');

                return ['id' => $project->id, 'name' => $project->name, 'client' => $project->client?->name, 'currency' => $currency, 'contract' => $contract, 'invoiced' => $invoiced,
                    'received' => (float) $invoices->sum('received'), 'outstanding' => (float) $invoices->sum('balance'), 'team' => $team, 'outsourcing' => $outside, 'other' => round($all - $team - $outside, 2), 'costs' => $all,
                    'estimated' => round($contract - $all, 2), 'actual' => round($flow('receipt') - $flow('refund') - $flow('out'), 2), 'margin' => $contract > 0 ? round(($contract - $all) / $contract * 100, 1) : null];
            });
        })->values();
    }

    /** Adds a line that sums the last columns. */
    private static function withTotal(array $rows, int $columns): array
    {
        if (count($rows) < 1) {
            return $rows;
        }
        $width = count($rows[0]);
        $total = array_fill(0, $width, '');
        $total[0] = 'Total';
        for ($i = $width - $columns; $i < $width; $i++) {
            $total[$i] = round(array_sum(array_column($rows, $i)), 2);
        }
        $rows[] = ['style' => 'grand', 'cells' => $total];

        return $rows;
    }
}
