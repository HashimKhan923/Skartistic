<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Document;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Support\Finance;
use App\Support\Period;
use App\Support\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    /** Currencies in use, most used first. Amounts in different currencies are never added together. */
    public static function currencies(): array
    {
        $used = DB::table('journal_lines')->groupBy('currency')->orderByRaw('count(*) desc')->pluck('currency')->all();

        return array_values(array_unique(array_merge($used ?: ['PKR'], LedgerAccount::money()->distinct()->pluck('currency')->all())));
    }

    public static function currency(Request $request): string
    {
        $all = self::currencies();

        return in_array($request->query('currency'), $all, true) ? $request->query('currency') : $all[0];
    }

    public function index(Request $request)
    {
        Finance::catchUp();
        $user = $request->user();
        $currency = self::currency($request);
        $period = Period::from($request);
        $open = Document::where('type', 'invoice')->whereIn('status', Document::OPEN)->where('currency', $currency);
        $owed = Expense::owed()->where('currency', $currency);
        $balance = DB::raw('total + adjusted - received');

        return view('admin.finance.overview', [
            'currencies' => self::currencies(), 'currency' => $currency, 'period' => $period,
            'totals'     => Reports::totals($period, $currency),
            'receivable' => (float) (clone $open)->sum($balance),
            'overdue'    => (float) (clone $open)->whereDate('due_date', '<', today())->sum($balance),
            'payable'    => (float) (clone $owed)->sum(DB::raw('amount - deduction - paid')),
            'accounts'   => LedgerAccount::money()->select('ledger_accounts.*')->withBalance()->where('is_active', true)->orderBy('name')->get(),
            'months'     => Reports::months($currency),
            'upcoming'   => (clone $open)->whereDate('due_date', '<=', today()->addDays(30))->orderBy('due_date')->limit(8)->get()->map(fn ($d) => ['in', $d->due_date, $d->number.' '.$d->client_name, $d->balance, $user->allowed('income.view') ? route('admin.finance.income.invoice', $d->id) : null])
                ->concat((clone $owed)->readableBy($user)->whereDate('due_date', '<=', today()->addDays(30))->orderBy('due_date')->limit(8)->get()->map(fn ($e) => ['out', $e->due_date, $e->title, $e->balance, $e->activityUrl()]))->sortBy(fn ($r) => $r[1])->take(8)->values(),
            'recent'     => JournalEntry::readableBy($user)->with('lines')->whereHas('lines', fn ($q) => $q->where('currency', $currency))->latest('date')->latest('id')->limit(8)->get(),
            'over'       => Budget::with(['account.parent', 'project'])->where('currency', $currency)->where(fn ($q) => $q->whereNull('month')->orWhereDate('month', today()->startOfMonth()))->get()->filter(fn ($b) => $b->spent > (float) $b->amount),
        ]);
    }
}
