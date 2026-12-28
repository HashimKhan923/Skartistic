@extends('admin.finance.layout')
@section('title', 'Receivables')
@section('content')
@php $f = $filters; $m = fn ($c, $v) => \App\Support\Finance::show($c, $v); $names = config('documents.types.invoice.statuses'); @endphp
@include('admin.finance.money-tabs', ['side' => 'in'])
<p class="fin-note">Invoices clients still have to pay. Drafts are not counted.</p>
<div class="fin-cards">@foreach($totals as $t)<div class="fin-card {{ $loop->first ? 'is-main' : '' }}"><span>Outstanding in {{ $t->currency }}</span><b>{{ $m($t->currency, $t->open) }}</b><small>{{ $t->n }} {{ Str::plural('invoice', $t->n) }}, {{ $m($t->currency, $t->late) }} overdue</small></div>@endforeach</div>
<form method="GET" class="row filters" style="margin-bottom:18px"><input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Client or invoice" aria-label="Search"><select class="form-control" name="due" aria-label="Due"><option value="">Any due date</option>@foreach(['overdue' => 'Overdue', 'week' => 'Due in 7 days', 'month' => 'Due in 30 days'] as $k => $l)<option value="{{ $k }}" @selected(($f['due'] ?? '') === $k)>{{ $l }}</option>@endforeach</select><button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.receivables') }}">Clear</a>@endif</form>
<div class="card">@if($invoices->isEmpty())<div class="empty"><x-icon name="badge-check" :size="36"/><b>{{ array_filter($f) ? 'Nothing matches these filters' : 'Nothing is outstanding' }}</b></div>@else
    <table class="fin-table"><thead><tr><th>Client</th><th>Invoice</th><th class="num">Amount</th><th class="num">Received</th><th class="num">Outstanding</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach($invoices as $d)<tr><td><b>{{ $d->client_name }}</b></td><td><a href="{{ route('admin.finance.income.invoice', $d) }}">{{ $d->number }}</a></td><td class="num">{{ $m($d->currency, $d->total + $d->adjusted) }}</td><td class="num">{{ number_format($d->received, 2) }}</td><td class="num"><b>{{ number_format($d->balance, 2) }}</b></td>
        <td style="white-space:nowrap">{{ $d->due_date?->format('j M Y') ?? 'No date' }}@if($d->is_overdue)<br><small class="bad">{{ trans_choice('{1} 1 day late|[2,*] :count days late', (int) $d->due_date->diffInDays(today())) }}</small>@endif</td><td><span class="badge {{ $d->is_overdue ? 'badge-red' : ($d->status === 'partial' ? 'badge-purple' : 'badge-warn') }}">{{ $d->is_overdue ? 'Overdue' : $names[$d->status] }}</span></td>
        <td>@can('income.create')<a class="btn btn-ghost btn-sm" href="{{ route('admin.finance.income.create', ['invoice' => $d->id]) }}" style="color:var(--a-text)">Record payment</a>@endcan</td></tr>@endforeach</tbody></table>@endif</div>
<div class="pagination-wrap">{{ $invoices->links() }}</div>
@endsection
