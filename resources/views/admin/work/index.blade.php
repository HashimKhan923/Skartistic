@extends('admin.layouts.app')
@section('title', $meta['many'])
@section('content')
@php
    $module = $meta['key'];
    $statuses = $module === 'clients' ? [] : $meta['model']::STATUSES;
    $tone = ['active' => 'badge-purple', 'in_progress' => 'badge-purple', 'completed' => 'badge-ok', 'done' => 'badge-ok', 'on_hold' => 'badge-warn'];
@endphp
<div class="page-actions">
    <form method="GET" class="row grow filters">
        <input class="form-control" type="search" name="q" value="{{ $search }}" placeholder="Search {{ strtolower($meta['many']) }}" aria-label="Search">
        @if($statuses)<select class="form-control" name="status" onchange="this.form.requestSubmit()" aria-label="Status"><option value="">All statuses</option>@if($module === 'tasks')<option value="open" @selected($status === 'open')>Not done</option>@endif @foreach($statuses as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select>@endif
        @if($module === 'tasks')<label class="form-check"><input type="checkbox" name="mine" value="1" onchange="this.form.requestSubmit()" @checked(request('mine'))> <span>Mine</span></label>@endif
        <button class="btn btn-ghost">Search</button>
        @if($search !== '' || $status !== '')<a class="btn btn-ghost" href="{{ route('admin.work.index', $module) }}">Clear</a>@endif
    </form>
    @can($module.'.create')<a href="{{ route('admin.work.create', $module) }}" class="btn btn-primary"><x-icon name="plus" :size="16"/> Add {{ strtolower($meta['one']) }}</a>@endcan
</div>
<div class="card">
    @forelse($records as $r)
    <div class="list-row">
        <span class="note-ico"><x-icon :name="$meta['icon']" :size="18"/></span>
        <a class="grow" href="{{ route('admin.work.edit', [$module, $r->id]) }}"><b>{{ $r->{$meta['name']} }}</b><small>
            @if($module === 'clients'){{ collect(auth()->user()->allowed('clients.sensitive') ? [$r->company, $r->email, $r->phone] : [$r->company])->filter()->implode(' · ') ?: 'No contact details' }}
            @elseif($module === 'projects'){{ collect([auth()->user()->allowed('clients.view') ? $r->client?->name : null, $r->deadline ? 'Due '.$r->deadline->format('j M Y') : null, $r->tasks_count ? $r->done_count.' of '.$r->tasks_count.' tasks done' : null])->filter()->implode(' · ') ?: 'No client or deadline' }}
            @else{{ collect([$r->project?->name, $r->assignee?->name, $r->due_date ? 'Due '.$r->due_date->format('j M Y') : null, $r->priority !== 'normal' ? \App\Models\Task::PRIORITIES[$r->priority].' priority' : null])->filter()->implode(' · ') ?: 'No due date' }}@endif
        </small></a>
        @php $due = $module === 'projects' ? $r->deadline : ($module === 'tasks' ? $r->due_date : null); @endphp
        @if($due && $due->lt(today()) && ! in_array($r->status, ['done', 'completed']))<span class="badge badge-red">Overdue</span>@endif
        @if($module === 'clients')
        <span class="muted hide-sm" style="font-size:13px">{{ $r->projects_count }} {{ Str::plural('project', $r->projects_count) }}, {{ $r->documents_count }} {{ Str::plural('document', $r->documents_count) }}</span>
        @can('invoice.create')<a class="btn btn-ghost btn-sm" href="{{ route('admin.documents.create', ['invoice', 'client' => $r->id]) }}">New invoice</a>@endcan
        @elseif(! auth()->user()->allowed($module.'.edit'))<span class="badge {{ $tone[$r->status] ?? 'badge-yellow' }}">{{ $statuses[$r->status] }}</span>
        @else
        <form method="POST" action="{{ route('admin.work.status', [$module, $r->id]) }}">@csrf @method('PATCH')
            <select name="status" class="status-pick badge {{ $tone[$r->status] ?? 'badge-yellow' }}" onchange="this.form.requestSubmit()" aria-label="Status of {{ $r->{$meta['name']} }}">@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected($r->status === $k)>{{ $l }}</option>@endforeach</select></form>
        @endif
        @can($module.'.delete')<form method="POST" action="{{ route('admin.work.destroy', [$module, $r->id]) }}" data-confirm="Delete {{ $r->{$meta['name']} }}?">@csrf @method('DELETE')<button class="icon-btn danger" aria-label="Delete"><x-icon name="trash" :size="16"/></button></form>@endcan
    </div>
    @empty
    <div class="empty"><x-icon :name="$meta['icon']" :size="34"/><b>{{ $search !== '' || $status !== '' ? 'Nothing matches' : 'No '.strtolower($meta['many']).' yet' }}</b>
        @if($search === '' && $status === '' && auth()->user()->allowed($module.'.create'))<br><a href="{{ route('admin.work.create', $module) }}" class="btn btn-primary">Add your first {{ strtolower($meta['one']) }}</a>@endif</div>
    @endforelse
</div>
<div class="pagination-wrap">{{ $records->links() }}</div>
@endsection
