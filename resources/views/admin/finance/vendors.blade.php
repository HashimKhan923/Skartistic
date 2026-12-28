@extends('admin.finance.layout')
@section('title', 'Third parties')
@section('content')
@php $f = $filters; @endphp
@if(auth()->user()->allowed('expenses.view'))@include('admin.finance.money-tabs', ['side' => 'out'])@endif
<div class="page-actions"><p>Agencies, freelancers, contractors, suppliers and service providers the company works with.</p>@can('vendors.create')<a class="btn btn-primary" href="{{ route('admin.finance.vendors.create') }}"><x-icon name="plus" :size="16"/> Add third party</a>@endcan</div>
<form method="GET" class="row filters" style="margin-bottom:18px"><input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Name, service or contact" aria-label="Search"><select class="form-control" name="type" aria-label="Type"><option value="">Any type</option>@foreach(config('finance.vendors') as $k => $l)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select><button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.vendors.index') }}">Clear</a>@endif</form>
<div class="card">@forelse($vendors as $v)<div class="list-row"><span class="note-ico"><x-icon name="handshake" :size="18"/></span><span class="grow"><b>@can('vendors.edit')<a href="{{ route('admin.finance.vendors.edit', $v) }}">{{ $v->name }}</a>@else{{ $v->name }}@endcan</b><small>{{ collect([config('finance.vendors')[$v->type], $v->business_name, Str::limit($v->services, 60), $v->phone])->filter()->implode(' · ') }}</small></span><span class="muted hide-sm" style="font-size:13px">{{ $v->engagements_count }} outsourced {{ Str::plural('job', $v->engagements_count) }}</span><span class="badge {{ $v->status === 'active' ? 'badge-ok' : 'badge-yellow' }}">{{ ucfirst($v->status) }}</span></div>
    @empty<div class="empty"><x-icon name="handshake" :size="36"/><b>{{ array_filter($f) ? 'Nothing matches these filters' : 'No third parties yet' }}</b></div>@endforelse</div>
<div class="pagination-wrap">{{ $vendors->links() }}</div>
@endsection
