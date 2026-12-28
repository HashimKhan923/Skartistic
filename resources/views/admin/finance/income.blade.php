@extends('admin.finance.layout')
@section('title', 'Income')
@section('content')
@php $f = $filters; $m = fn ($c, $v) => \App\Support\Finance::show($c, $v); @endphp
@include('admin.finance.money-tabs', ['side' => 'in'])
<div class="page-actions"><p>Payments that came in from clients, and refunds. One payment can cover several invoices, and what is left over stays as the client's credit.</p>@can('income.create')<a class="btn btn-primary" href="{{ route('admin.finance.income.create') }}"><x-icon name="plus" :size="16"/> Record payment</a>@endcan</div>
<form method="GET" class="row filters" style="margin-bottom:18px"><input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Client, invoice or reference" aria-label="Search">
    <select class="form-control" name="show" aria-label="Show"><option value="">All payments</option>@foreach(['credit' => 'With unused credit', 'refunds' => 'Refunds', 'void' => 'Cancelled'] as $k => $l)<option value="{{ $k }}" @selected(($f['show'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
    <input class="form-control" type="date" name="from" value="{{ $f['from'] ?? '' }}" aria-label="From"><input class="form-control" type="date" name="to" value="{{ $f['to'] ?? '' }}" aria-label="To"><button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.income.index') }}">Clear</a>@endif</form>
<div class="card">
    @forelse($payments as $p)
    <a class="list-row {{ $p->voided_at ? 'is-void' : '' }}" href="{{ route('admin.finance.income.show', $p) }}"><span class="note-ico"><x-icon :name="$p->kind === 'refund' ? 'arrow-up-right' : 'dollar'" :size="18"/></span>
        <span class="grow"><b>{{ $p->client?->name ?? $p->allocations->first()?->document?->client_name ?? 'No client' }}</b><small>{{ collect([$p->number, $p->date->format('j M Y'), $p->account->name, $p->allocations->whereNull('removed_at')->map(fn ($a) => $a->document?->number)->filter()->implode(', ')])->filter()->implode(' · ') }}</small></span>
        @if($p->voided_at)<span class="badge badge-red">Cancelled</span>@elseif($p->kind === 'refund')<span class="badge badge-warn">Refund</span>@elseif($p->available > 0)<span class="badge badge-purple">Credit {{ $m($p->currency, $p->available) }}</span>@endif
        <span class="sum">{{ $p->kind === 'refund' ? '−' : '+' }} {{ $m($p->currency, $p->amount) }}</span></a>
    @empty<div class="empty"><x-icon name="dollar" :size="36"/><b>{{ array_filter($f) ? 'Nothing matches these filters' : 'No payments recorded yet' }}</b>{{ $hasAccounts ? 'Record a payment when a client pays all or part of an invoice.' : 'Add a bank or cash account first, then record what clients pay.' }}</div>@endforelse
</div>
<div class="pagination-wrap">{{ $payments->links() }}</div>
@endsection
