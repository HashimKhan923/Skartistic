@extends('admin.finance.layout')
@section('title', 'Vendors')
@section('content')
@php $f = $filters; @endphp
@include('admin.finance.money-tabs', ['side' => 'out'])
<div class="page-actions"><p>Freelancers, agencies, suppliers and service providers the company pays.</p>@can('expenses.create')<a class="btn btn-primary" href="{{ route('admin.finance.vendors.create') }}"><x-icon name="plus" :size="16"/> Add vendor</a>@endcan</div>
<form method="GET" class="row filters" style="margin-bottom:18px"><input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Name, service or contact" aria-label="Search"><select class="form-control" name="type" aria-label="Type"><option value="">Any type</option>@foreach(config('finance.vendors') as $k => $l)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select><button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.vendors.index') }}">Clear</a>@endif</form>
<div class="card">@forelse($vendors as $v)<div class="list-row"><span class="note-ico"><x-icon name="handshake" :size="18"/></span><span class="grow"><b>@can('expenses.edit')<a href="{{ route('admin.finance.vendors.edit', $v) }}">{{ $v->name }}</a>@else{{ $v->name }}@endcan</b><small>{{ collect([config('finance.vendors')[$v->type], $v->business_name, Str::limit($v->services, 60), $v->phone])->filter()->implode(' · ') }}</small></span><span class="muted hide-sm" style="font-size:13px">{{ $v->expenses_count }} {{ Str::plural('expense', $v->expenses_count) }}</span><span class="badge {{ $v->status === 'active' ? 'badge-ok' : 'badge-yellow' }}">{{ ucfirst($v->status) }}</span></div>
    @empty<div class="empty"><x-icon name="handshake" :size="36"/><b>{{ array_filter($f) ? 'Nothing matches these filters' : 'No vendors yet' }}</b></div>@endforelse</div>
<div class="pagination-wrap">{{ $vendors->links() }}</div>
@endsection
