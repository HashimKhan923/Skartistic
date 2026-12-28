@extends('admin.finance.layout')
@section('title', 'Record payment')
@section('content')
@php $m = fn ($c, $v) => \App\Support\Finance::show($c, $v); $ordered = $invoice ? $open->sortBy(fn ($d) => $d->id === $invoice->id ? 0 : 1)->values() : $open; @endphp
<section class="card" style="max-width:920px;margin-bottom:20px"><div class="card-body form-grid" style="row-gap:0">
    <div class="form-group"><label class="form-label" for="who">Client</label><select class="form-control" id="who" data-picker data-go="{{ route('admin.finance.income.create') }}"><option value="">Choose a client</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected($client?->id === $c->id)>{{ $c->name }}{{ $c->company ? ' ('.$c->company.')' : '' }}</option>@endforeach</select></div>
    @if($unlinked->count() && ! $client)<div class="form-group"><span class="form-label">Invoices without a client record</span><div class="pills">@foreach($unlinked as $d)<a class="chip-link {{ $invoice?->id === $d->id ? 'on' : '' }}" href="{{ route('admin.finance.income.create', ['invoice' => $d->id]) }}">{{ $d->number }}</a>@endforeach</div></div>@endif
</div></section>
@if($client || $invoice)
<form method="POST" action="{{ route('admin.finance.income.store') }}" class="card" style="max-width:920px" @if($currency) data-currency="{{ $currency }}" @endif>@csrf
    @if($client)<input type="hidden" name="client_id" value="{{ $client->id }}">@endif
    <div class="card-head"><div class="card-title"><x-icon name="dollar"/> Payment from {{ $client?->name ?? $invoice->client_name }}</div></div>
    <div class="card-body">
        @if(! $currency)<div class="form-group" style="max-width:260px"><label class="form-label" for="cur">Currency of the payment</label><select class="form-control" id="cur" name="currency">@foreach(config('documents.currencies') as $c)<option @selected(old('currency', 'PKR') === $c)>{{ $c }}</option>@endforeach</select></div>
        @else<input type="hidden" name="currency" value="{{ $currency }}">@endif
        @include('admin.finance.pay-fields', ['side' => 'Received in', 'amount' => $invoice?->balance])
        <div class="form-group" style="max-width:420px"><label class="form-label" for="wh">Tax the client withheld</label><input class="form-control" id="wh" type="number" step="0.01" min="0" name="withheld" value="{{ old('withheld') }}" inputmode="decimal"><div class="form-hint">Fill this in only when the client kept back withholding tax. It counts as paid on the invoice and shows in the tax summary.</div></div>
        @if($ordered->count())<div data-spread><div class="row between" style="margin-bottom:6px"><div class="form-section-title" style="margin:0">Use it on</div><button type="button" class="btn btn-ghost btn-sm" data-fill>Fill in automatically</button></div>
            @foreach($ordered as $d)<div class="spread"><label for="s-{{ $d->id }}"><b>{{ $d->number }}{{ $d->title ? ', '.$d->title : '' }}</b><small>{{ $m($d->currency, $d->balance) }} open of {{ $m($d->currency, $d->total + $d->adjusted) }}{{ $d->due_date ? ', due '.$d->due_date->format('j M Y') : '' }}</small></label><input class="form-control" id="s-{{ $d->id }}" type="number" step="0.01" min="0" max="{{ $d->balance }}" name="spread[{{ $d->id }}]" data-open="{{ $d->balance }}" value="{{ old('spread.'.$d->id) }}" inputmode="decimal"></div>@endforeach
            <div class="sums" style="margin-top:14px"><span>Used on invoices <b data-used></b></span><span>{{ $client ? 'Kept as credit' : 'Not used' }} <b data-left></b></span></div><div class="bad" data-over hidden role="alert" style="margin-top:8px;font-size:14px">The invoices add up to more than the payment.</div></div>
        @else<p class="fin-note" style="margin:0">{{ $client?->name }} has no open invoices, so this is kept as an advance. You can use it on an invoice later.</p>@endif
        @if($others->count())<p class="form-hint" style="margin-top:14px">Open in another currency: @foreach($others as $d)<a href="{{ route('admin.finance.income.create', ['invoice' => $d->id]) }}" style="color:var(--p-text);font-weight:600">{{ $d->number }} ({{ $m($d->currency, $d->balance) }})</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>@endif
    </div>
    <div class="card-footer row"><button class="btn btn-primary">Record payment</button><a class="btn btn-ghost" href="{{ route('admin.finance.income.index') }}">Cancel</a></div></form>
@endif
@endsection
