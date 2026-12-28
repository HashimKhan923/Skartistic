@extends('admin.layouts.app')
@section('title', 'Approvals')
@section('content')
@php $tone = ['pending' => 'badge-warn', 'approved' => 'badge-ok', 'rejected' => 'badge-red', 'failed' => 'badge-red']; @endphp
<nav class="pills" style="margin-bottom:18px" aria-label="Status">@foreach(\App\Models\Approval::STATUSES + ['all' => 'All'] as $k => $l)<a class="chip-link {{ $status === $k ? 'on' : '' }}" href="{{ route('admin.approvals.index', ['status' => $k]) }}">{{ $l }} {{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</a>@endforeach</nav>
<div class="card" style="margin-bottom:24px">
    @forelse($approvals as $a)
    <a class="list-row" href="{{ route('admin.approvals.show', $a) }}"><span class="note-ico"><x-icon name="shield" :size="18"/></span><span class="grow"><b>{{ $a->label }}</b><small>{{ $a->requester?->name ?? 'Removed account' }} · {{ $a->created_at->diffForHumans() }}</small></span><span class="badge {{ $tone[$a->status] ?? 'badge-yellow' }}">{{ \App\Models\Approval::STATUSES[$a->status] }}</span></a>
    @empty<div class="empty"><x-icon name="shield" :size="34"/><b>{{ $status === 'pending' ? 'Nothing is waiting' : 'No requests here' }}</b>Sensitive actions that need a second person show up here.</div>@endforelse
</div>
<div class="pagination-wrap">{{ $approvals->links() }}</div>
@can('approvals.settings')
<form method="POST" action="{{ route('admin.approvals.rules') }}" class="card" style="max-width:720px">@csrf @method('PUT')
    <div class="card-head"><div class="card-title"><x-icon name="sliders"/> What needs approval</div></div>
    <div class="card-body stack">@foreach(config('access.approvals') as $k => $l)<label class="toggle"><input type="checkbox" name="rules[{{ $k }}]" value="1" @checked($rules[$k])><i></i> {{ $l }}</label>@endforeach
        <p class="form-hint">Applies to everyone except the Super Admin, who acts directly. Nobody can approve their own request.</p></div>
    <div class="card-footer"><button class="btn btn-primary">Save rules</button></div></form>
@endcan
@endsection
