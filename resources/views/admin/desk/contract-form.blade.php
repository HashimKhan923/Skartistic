@extends('admin.finance.layout')
@php $c = $contract; $v = fn ($k) => old($k, $c->$k instanceof \Carbon\Carbon ? $c->$k->toDateString() : $c->$k); @endphp
@section('title', $c->exists ? 'Edit '.$c->title : 'Add maintenance contract')
@section('content')
<form method="POST" action="{{ $c->exists ? route('admin.contracts.update', $c) : route('admin.contracts.store') }}" class="card" style="max-width:920px">@csrf @if($c->exists) @method('PUT') @endif
    <div class="card-body form-grid" style="row-gap:0">
        <div class="form-group"><label class="form-label" for="title">Maintenance service <span class="req">*</span></label><input class="form-control" id="title" name="title" value="{{ $v('title') }}" required maxlength="255" placeholder="Website care and updates"></div>
        <div class="form-group"><label class="form-label" for="website">Website</label><input class="form-control" id="website" name="website" value="{{ $v('website') }}" maxlength="255" placeholder="example.com"></div>
        @include('admin.desk.links', ['record' => $c, 'show' => ['client'], 'clientRequired' => true])
        <div class="form-group"><label class="form-label" for="amount">Amount for each period <span class="req">*</span></label><input class="form-control" id="amount" type="number" step="0.01" min="0.01" name="amount" value="{{ $v('amount') }}" required inputmode="decimal"><div class="form-hint">Before tax.</div></div>
        <div class="form-group"><label class="form-label" for="currency">Currency</label><select class="form-control" id="currency" name="currency">@foreach(config('documents.currencies') as $x)<option @selected($v('currency') === $x)>{{ $x }}</option>@endforeach</select></div>
        @include('admin.desk.cycle', ['record' => $c, 'label' => 'Billing cycle'])
        <div class="form-group"><label class="form-label" for="tax">Tax %</label><input class="form-control" id="tax" type="number" step="0.01" min="0" max="100" name="tax" value="{{ (float) $v('tax') ? $v('tax') : '' }}" inputmode="decimal"></div>
        <div class="form-group"><label class="form-label" for="start_date">Contract starts <span class="req">*</span></label><input class="form-control" id="start_date" type="date" name="start_date" value="{{ $v('start_date') }}" required></div>
        <div class="form-group"><label class="form-label" for="end_date">Contract ends</label><input class="form-control" id="end_date" type="date" name="end_date" value="{{ $v('end_date') }}"><div class="form-hint">Leave empty when there is no end date.</div></div>
        <div class="form-group"><label class="form-label" for="bill_from">Bill here from <span class="req">*</span></label><input class="form-control" id="bill_from" type="date" name="bill_from" value="{{ $v('bill_from') }}" required><div class="form-hint">For a contract that is already running, choose the first period not invoiced yet. Earlier ones are left out.</div></div>
        <div class="form-group"><label class="form-label" for="due_days">Days to pay</label><input class="form-control" id="due_days" type="number" min="0" max="365" name="due_days" value="{{ $v('due_days') }}" required inputmode="numeric"><div class="form-hint">Counted from the first day of each period.</div></div>
        <div class="form-group"><label class="form-label" for="invoicing">When a period begins</label><select class="form-control" id="invoicing" name="invoicing">@foreach(config('work.invoicing') as $k => $l)@if($k !== 'issue' || $c->invoicing === 'issue' || auth()->user()->allowed('invoice.create'))<option value="{{ $k }}" @selected($v('invoicing') === $k)>{{ $l }}</option>@endif @endforeach</select></div>
        <div class="form-group"><label class="form-label" for="lead_days">Prepare the invoice early by</label><input class="form-control" id="lead_days" type="number" min="0" max="60" name="lead_days" value="{{ $v('lead_days') }}" required inputmode="numeric"><div class="form-hint">Days before the period begins.</div></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="scope">What is included</label><textarea class="form-control" id="scope" name="scope" rows="3" style="min-height:90px">{{ $v('scope') }}</textarea></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="notes">Private notes</label><textarea class="form-control" id="notes" name="notes" rows="2" style="min-height:74px">{{ $v('notes') }}</textarea></div>
        @if(! $c->exists)<div class="form-group"><label class="form-label" for="status">State</label><select class="form-control" id="status" name="status"><option value="active">Active</option><option value="draft" @selected(old('status') === 'draft')>Draft, no invoices yet</option></select></div>@endif
    </div>
    @if($c->exists)<div class="card-body" style="border-top:1px solid var(--a-line)"><p class="fin-note" style="margin:0">Changes apply to periods that have no invoice yet. Invoices already made stay as they are.</p></div>@endif
    <div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save contract</button><a class="btn btn-ghost" href="{{ $c->exists ? $c->activityUrl() : route('admin.contracts.index') }}">Cancel</a></div></form>
@can('clients.create')@include('admin.partials.quick-client')@endcan
@endsection
