@extends('admin.finance.layout')
@section('title', 'Finance')
@section('content')
@php $m = fn ($v) => \App\Support\Finance::show($currency, $v); $me = auth()->user(); $peak = max(1, ...array_map(fn ($x) => max($x['income'], $x['expense']), $months)); @endphp
<div class="page-actions"><p>Figures come from the ledger for {{ $period->label() }}. Invoiced money and received money are shown apart.</p>
    <div class="row">@can('income.create')<a class="btn btn-primary" data-allowed="1" href="{{ route('admin.finance.income.create') }}"><x-icon name="plus" :size="16"/> Record payment</a>@endcan @can('expenses.create')<a class="btn btn-ghost" data-allowed="1" href="{{ route('admin.finance.expenses.create') }}"><x-icon name="plus" :size="16"/> Add expense</a>@endcan</div></div>
@include('admin.finance.period')
<div class="fin-cards">
    @foreach([
        ['Payments received', $totals['received'], 'Money that arrived in this period, minus refunds', 'is-main'],
        ['Total invoiced', $totals['invoiced'], 'Invoices issued in this period, paid or not'],
        ['Expenses', $totals['expenses'], $m($totals['paid_out']).' paid out in this period'],
        ['Estimated profit', $totals['estimated'], 'Invoiced income, without sales tax, minus costs'],
        ['Actual cash result', $totals['actual'], 'Received minus paid out'],
        ['Clients owe you', $receivable, 'All open invoices today'],
        ['Overdue from clients', $overdue, 'Past the due date today', $overdue > 0 ? 'late' : ''],
        ['You owe', $payable, 'Unpaid expenses and team payments today'],
    ] as $c)
    <div class="fin-card {{ $c[3] ?? '' }}"><span>{{ $c[0] }}</span><b class="{{ ($c[3] ?? '') === 'late' || ($c[1] < 0 && ($c[3] ?? '') !== 'is-main') ? 'bad' : '' }}">{{ $m($c[1]) }}</b><small>{{ $c[2] }}</small></div>
    @endforeach
</div>
@if($over->count())<div class="alert alert-danger" role="alert">@foreach($over as $b)<div><x-icon name="alert" :size="16"/> {{ $b->label }} is over budget: {{ $m($b->spent) }} of {{ $m($b->amount) }}</div>@endforeach</div>@endif
<div class="fin-grid">
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="bars"/> Income and costs, last 12 months</div><div class="legend"><span><i></i> Income</span><span><i class="two"></i> Costs</span></div></div>
        <div class="card-body"><div class="bars">@foreach($months as $x)<button type="button" data-full="{{ $x['full'] }}" data-a="{{ $m($x['income']) }}" data-b="{{ $m($x['expense']) }}" aria-label="{{ $x['full'] }}: income {{ $m($x['income']) }}, costs {{ $m($x['expense']) }}"><span><i style="height:{{ max(0, round($x['income'] / $peak * 100, 1)) }}%"></i><i style="height:{{ max(0, round($x['expense'] / $peak * 100, 1)) }}%"></i></span><small>{{ $x['label'] }}</small></button>@endforeach</div></div>
        <details class="box" style="margin:0;border-top:1px solid var(--a-line)"><summary>Show as a table, with cash flow</summary><table class="fin-table"><thead><tr><th>Month</th><th class="num">Income</th><th class="num">Costs</th><th class="num">Money in</th><th class="num">Money out</th><th class="num">Net cash</th></tr></thead><tbody>
            @foreach(array_reverse($months) as $x)<tr><td>{{ $x['full'] }}</td>@foreach([$x['income'], $x['expense'], $x['in'], $x['out'], $x['in'] - $x['out']] as $v)<td class="num">{{ number_format($v, 2) }}</td>@endforeach</tr>@endforeach</tbody></table></details>
    </section>
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="wallet"/> Account balances</div><a class="btn btn-ghost btn-sm" href="{{ route('admin.finance.accounts.index') }}">All accounts</a></div>
        @forelse($accounts as $a)<a class="list-row" href="{{ route('admin.finance.accounts.show', $a) }}"><span class="grow"><b>{{ $a->name }}</b><small>{{ config('finance.kinds')[$a->kind] }}</small></span><span class="sum {{ $a->balance < 0 ? 'bad' : '' }}">{{ \App\Support\Finance::show($a->currency, $a->balance) }}</span></a>
        @empty<div class="empty"><b>No accounts yet</b>Add your bank, cash and wallet accounts with their opening balances to start.@can('finance.create')<br><a class="btn btn-primary" href="{{ route('admin.finance.accounts.index') }}">Add an account</a>@endcan</div>@endforelse</section>
</div>
<div class="cols">
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="calendar"/> Due in the next 30 days</div></div>
        @forelse($upcoming as [$side, $due, $title, $amount, $url])<a class="list-row" @if($url) href="{{ $url }}" @endif><span class="grow"><b>{{ $title }}</b><small>{{ $side === 'in' ? 'To receive' : 'To pay' }} · <span class="{{ $due->lt(today()) ? 'bad' : '' }}">{{ $due->lt(today()) ? 'Overdue since' : 'Due' }} {{ $due->format('j M Y') }}</span></small></span><span class="sum">{{ $side === 'in' ? '+' : '−' }} {{ $m($amount) }}</span></a>
        @empty<div class="empty">Nothing is due.</div>@endforelse</section>
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="activity"/> Recent transactions</div><a class="btn btn-ghost btn-sm" href="{{ route('admin.finance.ledger.index') }}">Open ledger</a></div>
        @forelse($recent as $e)<a class="list-row" href="{{ route('admin.finance.ledger.show', $e) }}"><span class="grow"><b>{{ $e->description }}</b><small>{{ $e->number }} · {{ $e->date->format('j M Y') }}</small></span><span class="sum">{{ $m($e->lines->where('currency', $currency)->sum('debit')) }}</span></a>
        @empty<div class="empty">Transactions appear here as invoices, payments and expenses are recorded.</div>@endforelse</section>
</div>
@endsection
