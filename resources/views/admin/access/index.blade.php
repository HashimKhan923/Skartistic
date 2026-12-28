@extends('admin.layouts.app')
@section('title', 'Team Access')
@section('content')
@php $me = auth()->user(); $tone = ['active' => 'badge-ok', 'inactive' => 'badge-yellow', 'suspended' => 'badge-red']; @endphp
<div class="page-actions"><p>Each person gets their own login and a role. What they do in this dashboard is recorded in the audit log.</p>
    @can('monitoring.view')<a class="btn btn-ghost" href="{{ route('admin.monitoring.index') }}"><x-icon name="activity" :size="16"/> Live activity</a>@endcan @can('access.create')<a class="btn btn-primary" href="{{ route('admin.access.users.create') }}"><x-icon name="user-plus" :size="16"/> Add person</a>@endcan</div>
<div class="card" style="margin-bottom:24px">
    <div class="card-head"><div class="card-title"><x-icon name="users"/> People</div></div>
    @foreach($users as $u)
    <a class="list-row" href="{{ route('admin.access.users.show', $u) }}">
        <span class="user-avatar">@if($u->avatar)<img src="{{ asset('storage/'.$u->avatar) }}" alt="">@else{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}@endif</span>
        <span class="grow"><b>{{ $u->name }}@if($u->is($me)) (you)@endif</b><small>{{ collect([$u->designation, $u->accessRole?->name ?? 'No role', $u->last_login_at ? 'Last sign-in '.$u->last_login_at->diffForHumans() : 'Never signed in'])->filter()->implode(' · ') }}</small></span>
        @if($signedIn[$u->id] ?? 0)<span class="badge badge-purple hide-sm">Signed in</span>@endif
        @if($u->status === 'active' && $u->access_expires_at)<span class="badge {{ $u->access_expires_at->isPast() ? 'badge-red' : 'badge-warn' }}">{{ $u->access_expires_at->isPast() ? 'Expired' : 'Until '.$u->access_expires_at->format('j M') }}</span>
        @else<span class="badge {{ $tone[$u->status] ?? 'badge-yellow' }}">{{ \App\Models\User::STATUSES[$u->status] ?? $u->status }}</span>@endif
    </a>
    @endforeach
</div>
<div class="pagination-wrap">{{ $users->links() }}</div>
<div class="card">
    <div class="card-head"><div class="card-title"><x-icon name="shield"/> Roles</div>@can('access.settings')<a class="btn btn-ghost btn-sm" href="{{ route('admin.access.roles.create') }}"><x-icon name="plus" :size="15"/> Add role</a>@endcan</div>
    @foreach($roles as $r)
    <a class="list-row" @can('access.settings') @if(!$r->is_super) href="{{ route('admin.access.roles.edit', $r) }}" @endif @endcan><span class="note-ico"><x-icon name="{{ $r->is_super ? 'award' : 'shield' }}" :size="18"/></span>
        <span class="grow"><b>{{ $r->name }}</b><small>{{ $r->description ?: 'No description' }}</small></span>
        <span class="muted" style="font-size:13px">{{ $r->users_count }} {{ Str::plural('person', $r->users_count) }}</span></a>
    @endforeach
</div>
@endsection
