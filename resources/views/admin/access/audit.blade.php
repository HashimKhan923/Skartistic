@extends('admin.layouts.app')
@section('title', 'Audit Log')
@section('content')
@php
    $say = fn ($v) => ucfirst(str_replace('_', ' ', (string) $v));
    $show = fn ($v) => $v === null ? 'empty' : (is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $tone = ['deleted' => 'badge-red', 'denied' => 'badge-red', 'login_failed' => 'badge-red', 'login_blocked' => 'badge-red', 'created' => 'badge-ok', 'updated' => 'badge-purple'];
@endphp
<form method="GET" class="row filters" style="margin-bottom:18px">
    <input class="form-control" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search records" aria-label="Search records">
    <select class="form-control" name="user" aria-label="Person"><option value="">Everyone</option>@foreach($people as $id => $n)<option value="{{ $id }}" @selected(($filters['user'] ?? '') == $id)>{{ $n }}</option>@endforeach</select>
    <select class="form-control" name="action" aria-label="Action"><option value="">Any action</option>@foreach($actions as $a)<option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ $say($a) }}</option>@endforeach</select>
    <select class="form-control" name="type" aria-label="Record type"><option value="">Any record</option>@foreach($types as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? '') === $t)>{{ $say($t) }}</option>@endforeach</select>
    <input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date"><input class="form-control" type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date">
    <button class="btn btn-primary">Filter</button>@if(array_filter($filters))<a class="btn btn-ghost" href="{{ route('admin.audit.index') }}">Clear</a>@endif
    @can('audit.export')<a class="btn btn-ghost" data-no-curtain href="{{ route('admin.audit.export', array_filter($filters)) }}"><x-icon name="download" :size="16"/> CSV</a>@endcan
</form>
<div class="card">
    @forelse($logs as $log)
    <details class="list-edit"><summary class="list-row"><span class="grow"><b>{{ $log->subject_label ?: ($log->user_name ?? 'Unknown') }}</b><small>{{ collect([$log->user_name ?? 'Not signed in', $log->subject_type ? $say($log->subject_type) : null, $log->created_at->format('j M Y, H:i:s')])->filter()->implode(' · ') }}</small></span>
        @unless($log->is_intact)<span class="badge badge-red">Altered in database</span>@endunless<span class="badge {{ $tone[$log->action] ?? 'badge-yellow' }}">{{ $say($log->action) }}</span></summary>
        <div class="card-body"><dl class="facts">
            @can('audit.sensitive')@foreach(array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))) as $k)<div><dt>{{ $say($k) }}</dt><dd>@if($log->old_values !== null)<s>{{ $show($log->old_values[$k] ?? null) }}</s>@endif @if($log->new_values !== null)<span>{{ $show($log->new_values[$k] ?? null) }}</span>@endif</dd></div>@endforeach
            @else @if($log->old_values || $log->new_values)<div><dt>Changed</dt><dd>{{ implode(', ', array_map($say, array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))))) }}</dd></div>@endif @endcan
            <div><dt>Session</dt><dd>{{ collect([$log->ip, $log->user_agent, $log->session])->filter()->implode(' · ') ?: 'Not recorded' }}</dd></div></dl></div></details>
    @empty<div class="empty"><x-icon name="eye" :size="34"/><b>Nothing recorded</b>{{ array_filter($filters) ? 'Nothing matches these filters.' : 'Changes, sign-ins and downloads will show up here.' }}</div>@endforelse
</div>
<div class="pagination-wrap">{{ $logs->links() }}</div>
@endsection
