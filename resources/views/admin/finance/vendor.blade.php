@extends('admin.finance.layout')
@section('title', $vendor->exists ? $vendor->name : 'Add vendor')
@section('content')
@php $v = $vendor; $m = fn ($c, $x) => \App\Support\Finance::show($c, $x); @endphp
<div class="page-actions"><a class="btn btn-ghost" href="{{ route('admin.finance.vendors.index') }}"><x-icon name="arrow-left" :size="16"/> Vendors</a>@if($v->exists)@can('expenses.create')<a class="btn btn-primary" href="{{ route('admin.finance.expenses.create', ['vendor' => $v->id]) }}"><x-icon name="plus" :size="16"/> Add expense</a>@endcan @endif</div>
<div class="{{ $v->exists ? 'fin-grid' : '' }}">
<form method="POST" action="{{ $v->exists ? route('admin.finance.vendors.update', $v) : route('admin.finance.vendors.store') }}" class="card" style="max-width:920px">@csrf @if($v->exists) @method('PUT') @endif
    @if(session('duplicate'))<div class="card-body" style="padding-bottom:0"><label class="form-check"><input type="checkbox" name="keep_both" value="1"> This is a different vendor. Add it anyway.</label></div>@endif
    <div class="card-body form-grid" style="row-gap:0">
        @foreach(['name' => ['Name', 'text'], 'business_name' => ['Business name', 'text'], 'contact_person' => ['Contact person', 'text'], 'email' => ['Email', 'email'], 'phone' => ['Phone', 'tel']] as $k => [$l, $t])<div class="form-group"><label class="form-label" for="v-{{ $k }}">{{ $l }} @if($k === 'name')<span class="req">*</span>@endif</label><input class="form-control" id="v-{{ $k }}" type="{{ $t }}" name="{{ $k }}" value="{{ old($k, $v->$k) }}" @required($k === 'name')></div>@endforeach
        <div class="form-group"><label class="form-label" for="v-type">Type</label><select class="form-control" id="v-type" name="type">@foreach(config('finance.vendors') as $k => $l)<option value="{{ $k }}" @selected(old('type', $v->type) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="v-status">Status</label><select class="form-control" id="v-status" name="status">@foreach(['active', 'inactive'] as $k)<option value="{{ $k }}" @selected(old('status', $v->status) === $k)>{{ ucfirst($k) }}</option>@endforeach</select></div>
        @foreach(['services' => 'Services', 'address' => 'Address', 'agreement' => 'Agreement details', 'notes' => 'Notes'] as $k => $l)<div class="form-group" style="grid-column:1/-1"><label class="form-label" for="v-{{ $k }}">{{ $l }}</label><textarea class="form-control" id="v-{{ $k }}" name="{{ $k }}" rows="2" style="min-height:74px">{{ old($k, $v->$k) }}</textarea></div>@endforeach
    </div><div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save vendor</button></div></form>
@if($v->exists)<div class="fin-stack">
    @foreach($totals as $t)<div class="fin-card"><span>Agreed in {{ $t->currency }}</span><b>{{ $m($t->currency, $t->agreed) }}</b><small>{{ $m($t->currency, $t->paid) }} paid, {{ $m($t->currency, $t->agreed - $t->paid) }} still owed</small></div>@endforeach
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="wallet"/> Latest expenses</div></div>@forelse($expenses as $e)<a class="list-row" href="{{ $e->activityUrl() }}"><span class="grow"><b>{{ $e->title }}</b><small>{{ collect([$e->date->format('j M Y'), $e->project?->name, $m($e->currency, $e->payable)])->filter()->implode(' · ') }}</small></span><span class="badge {{ $e->status[1] }}">{{ $e->status[0] }}</span></a>@empty<div class="empty">Nothing recorded for this vendor yet.</div>@endforelse</section>
    @can('expenses.delete')<form method="POST" action="{{ route('admin.finance.vendors.destroy', $v) }}" data-confirm="Delete {{ $v->name }}?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm"><x-icon name="trash" :size="15"/> Delete vendor</button></form>@endcan
</div>@endif</div>
@endsection
