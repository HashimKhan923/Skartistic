@extends('admin.layouts.app')
@section('title', 'Approval request')
@section('content')
@php
    $a = $approval; $role = isset($a->payload['role_id']) ? \App\Models\Role::find($a->payload['role_id']) : null;
    $name = fn ($ability) => (config('access.sections.'.explode('.', $ability)[0].'.label') ?? $ability).': '.strtolower(config('access.actions.'.explode('.', $ability)[1]) ?? '');
@endphp
<div class="card" style="max-width:860px;margin-bottom:20px">
    <div class="card-head"><div class="card-title"><x-icon name="shield"/> {{ $a->label }}</div><span class="badge {{ ['pending' => 'badge-warn', 'approved' => 'badge-ok', 'cancelled' => 'badge-yellow'][$a->status] ?? 'badge-red' }}">{{ \App\Models\Approval::STATUSES[$a->status] }}</span></div>
    <div class="card-body"><dl class="facts">
        <div><dt>Asked by</dt><dd>{{ $a->requester?->name ?? 'Removed account' }}, {{ $a->created_at->format('j M Y, H:i') }}</dd></div>
        @if($a->reason)<div><dt>Reason</dt><dd>{{ $a->reason }}</dd></div>@endif
        @if($role)<div><dt>New role</dt><dd>{{ $role->name }}</dd></div>@endif
        @if($a->action === 'grant')<div><dt>Ends</dt><dd>{{ ! empty($a->payload['expires_at']) ? \Carbon\Carbon::parse($a->payload['expires_at'])->format('j M Y, H:i') : 'No end date' }}</dd></div>@endif
        @if($a->action === 'role' && $a->status === 'pending' && $a->subject)
        @php $add = array_diff($a->payload['permissions'], $a->subject->permissions); $drop = array_diff($a->subject->permissions, $a->payload['permissions']); $wider = collect($a->payload['scopes'])->filter(fn ($v, $k) => $v !== ($a->subject->scopes[$k] ?? 'all')); @endphp
        <div><dt>Adds</dt><dd>{{ $add ? implode(', ', array_map($name, $add)) : 'Nothing' }}</dd></div><div><dt>Removes</dt><dd>{{ $drop ? implode(', ', array_map($name, $drop)) : 'Nothing' }}</dd></div>
        @if($wider->isNotEmpty())<div><dt>Records</dt><dd>{{ $wider->map(fn ($v, $k) => config("access.sections.$k.label").': '.($v === 'all' ? 'all records' : 'assigned only'))->implode(', ') }}</dd></div>@endif
        @endif
        @if($a->action === 'deploy' && $a->subject)<div><dt>Release</dt><dd>@if($a->subject->release->isVisibleTo(auth()->user()))<a href="{{ $a->subject->release->activityUrl() }}" style="color:var(--p-text);font-weight:600">{{ $a->subject->release->number }}</a>, @endif{{ $a->subject->release->bugs()->count() }} bugs and {{ $a->subject->release->tasks()->count() }} tasks. Carried out by {{ $a->subject->person?->name ?? 'a removed account' }}</dd></div>@endif
        @if($a->action === 'restore' && $a->subject)<div><dt>Backup</dt><dd>@can('backups.view')<a href="{{ route('admin.backups.show', $a->subject->backup_id) }}" style="color:var(--p-text);font-weight:600">{{ $a->subject->backup->number }}</a>. @endcan Data changed after {{ $a->subject->backup->started_at->format('j M Y, H:i') }} would be replaced. Approving allows it for one day; it is run from the backup page.</dd></div>@endif
        @if($a->decided_at)<div><dt>Decided</dt><dd>{{ $a->decider?->name ?? $a->requester?->name }}, {{ $a->decided_at->format('j M Y, H:i') }}@if($a->outcome). {{ $a->outcome }}@endif</dd></div>@endif
    </dl></div>
    @if($canDecide)
    <form method="POST" action="{{ route('admin.approvals.decide', $a->id) }}" class="card-footer">@csrf
        <label class="form-label" for="c">Comment (needed to reject)</label><textarea class="form-control" id="c" name="comment" rows="2" style="min-height:74px">{{ old('comment') }}</textarea>
        <div class="row" style="margin-top:14px"><button class="btn btn-primary" name="decision" value="approve">{{ in_array($a->action, ['deploy', 'restore']) ? 'Approve' : 'Approve and do it now' }}</button><button class="btn btn-ghost" name="decision" value="reject">Reject</button></div></form>
    @elseif($a->status === 'pending')
    <div class="card-footer row">{{ $a->requested_by === auth()->id() ? 'Waiting for someone else to approve this.' : 'You do not have the access needed to approve this one.' }}
        @if($a->requested_by === auth()->id())<form method="POST" action="{{ route('admin.approvals.cancel', $a->id) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Cancel request</button></form>@endif</div>
    @endif
</div>
<div class="card" style="max-width:860px"><div class="card-head"><div class="card-title"><x-icon name="message"/> Comments</div></div>
    @foreach($a->comments as $c)<div class="list-row"><span class="grow"><b>{{ $c->user?->name ?? 'Removed account' }}</b><small style="white-space:pre-line">{{ $c->body }}</small></span><small>{{ $c->created_at->diffForHumans() }}</small></div>@endforeach
    <form method="POST" action="{{ route('admin.approvals.comment', $a->id) }}" class="card-footer row">@csrf<input class="form-control grow" name="body" required maxlength="2000" placeholder="Write a comment" aria-label="Comment"><button class="btn btn-ghost">Add</button></form></div>
@endsection
