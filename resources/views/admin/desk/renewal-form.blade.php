@extends('admin.finance.layout')
@php $r = $renewal; $v = fn ($k) => old($k, $r->$k instanceof \Carbon\Carbon ? $r->$k->toDateString() : $r->$k); @endphp
@section('title', $r->exists ? 'Edit '.$r->name : 'Add renewal')
@section('content')
<form method="POST" action="{{ $r->exists ? route('admin.renewals.update', $r) : route('admin.renewals.store') }}" class="card" style="max-width:920px">@csrf @if($r->exists) @method('PUT') @endif
    <div class="card-body form-grid" style="row-gap:0">
        <div class="form-group"><label class="form-label" for="name">Name <span class="req">*</span></label><input class="form-control" id="name" name="name" value="{{ $v('name') }}" required maxlength="255" placeholder="example.com"></div>
        <div class="form-group"><label class="form-label" for="type">Type</label><select class="form-control" id="type" name="type">@foreach(config('work.renewal_types') as $k => $l)<option value="{{ $k }}" @selected($v('type') === $k)>{{ $l }}</option>@endforeach</select></div>
        @include('admin.desk.links', ['record' => $r, 'show' => ['client', 'vendor'], 'noClient' => 'The company itself', 'vendorLabel' => 'Provider'])
        <div class="form-group"><label class="form-label" for="expires_on">Renewal or end date <span class="req">*</span></label><input class="form-control" id="expires_on" type="date" name="expires_on" value="{{ $v('expires_on') }}" required></div>
        @include('admin.desk.cycle', ['record' => $r, 'label' => 'Renews'])
        <div class="form-group"><label class="form-label" for="paid_by">Who pays the provider</label><select class="form-control" id="paid_by" name="paid_by"><option value="company">The company</option><option value="client" @selected($v('paid_by') === 'client')>The client, directly</option></select><div class="form-hint">When the company pays, a confirmed renewal is added to Expenses.</div></div>
        @if($sensitive)<div class="form-group"><label class="form-label" for="cost">Renewal cost</label><input class="form-control" id="cost" type="number" step="0.01" min="0" name="cost" value="{{ $v('cost') }}" inputmode="decimal"></div>
        <div class="form-group"><label class="form-label" for="currency">Currency</label><select class="form-control" id="currency" name="currency">@foreach(config('documents.currencies') as $x)<option @selected($v('currency') === $x)>{{ $x }}</option>@endforeach</select></div>@else<input type="hidden" name="currency" value="{{ $r->currency }}">@endif
        <div class="form-group"><label class="form-label" for="status">Status</label><select class="form-control" id="status" name="status"><option value="active">Active</option><option value="cancelled" @selected($v('status') === 'cancelled')>Cancelled, no more reminders</option></select></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-check"><input type="checkbox" name="auto_renew" value="1" @checked(old('auto_renew', $r->auto_renew))> The provider renews this automatically</label><div class="form-hint">You are still asked to check it, because a card can fail.</div></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-check"><input type="checkbox" name="own_reminders" value="1" @checked(old('own_reminders', $r->reminders !== null))> Use different reminder days for this one</label><div data-when="own_reminders=1" hidden style="margin-top:12px">@include('admin.desk.days', ['chosen' => old('reminders', $r->reminder_days)])</div></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="notes">Notes</label><textarea class="form-control" id="notes" name="notes" rows="2" style="min-height:74px" aria-describedby="n-h">{{ $v('notes') }}</textarea><div class="form-hint" id="n-h">Do not write passwords or account logins here.</div></div>
    </div><div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save</button><a class="btn btn-ghost" href="{{ $r->exists ? $r->activityUrl() : route('admin.renewals.index') }}">Cancel</a></div></form>
@can('clients.create')@include('admin.partials.quick-client')@endcan
@endsection
