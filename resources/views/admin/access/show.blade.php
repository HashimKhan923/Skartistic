@extends('admin.layouts.app')
@section('title', $person->name)
@section('content')
@php $what = ['login' => 'Signed in', 'logout' => 'Signed out', 'login_failed' => 'Wrong password', 'login_blocked' => 'Sign-in refused', 'password_changed' => 'Password changed', 'access_ended' => 'Access ended', 'sessions_ended' => 'Signed out everywhere', 'setup_link' => 'Password link created', 'denied' => 'Refused']; @endphp
@if(session('setup_link'))
<div class="card" style="margin-bottom:20px"><div class="card-body"><label class="form-label" for="sl">Password link for {{ $person->name }}</label>
    <div class="row"><input class="form-control grow" id="sl" readonly value="{{ session('setup_link') }}" onfocus="this.select()"><button type="button" class="btn btn-primary" data-copy="#sl">Copy link</button></div>
    <div class="form-hint">Send it to them privately. It works once, for {{ config('auth.passwords.users.expire') }} minutes, and is not shown again.</div></div></div>
@endif
@unless($manage)<div class="alert">{{ $person->is(auth()->user()) ? 'This is your own account. Change your details under My Profile; only another administrator can change your access.' : 'You can look at this account but not change it.' }}</div>@endunless
<div class="work-grid">
<div class="work-side">
    <form method="POST" action="{{ route('admin.access.users.update', $person) }}" class="card">@csrf @method('PUT')
        <div class="card-head"><div class="card-title"><x-icon name="user"/> Account</div><span class="badge {{ $person->isActive() ? 'badge-ok' : 'badge-red' }}">{{ $person->status === 'active' && ! $person->isActive() ? 'Expired' : \App\Models\User::STATUSES[$person->status] }}</span></div>
        <fieldset class="card-body form-grid plain" style="row-gap:0" @disabled(! $manage)>@include('admin.access.fields')</fieldset>
        @if($manage)<div class="card-footer"><button class="btn btn-primary">Save account</button></div>@endif
    </form>

    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="shield"/> Role</div><b>{{ $person->accessRole?->name ?? 'No role' }}</b></div>
        @if($manage)<form method="POST" action="{{ route('admin.access.users.role', $person) }}" class="card-body">@csrf @method('PUT')
            <div class="form-grid"><div class="form-group" style="margin:0"><label class="form-label" for="role">New role</label><select class="form-control" id="role" name="role_id">@foreach($roles as $r)<option value="{{ $r->id }}" @selected($person->role_id === $r->id)>{{ $r->name }}</option>@endforeach</select></div>
            <div class="form-group" style="margin:0"><label class="form-label" for="rr">Reason (optional)</label><input class="form-control" id="rr" name="reason"></div></div>
            <button class="btn btn-primary" style="margin-top:16px">Change role</button></form>@endif
    </section>

    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="lock"/> Extra access</div></div>
        @forelse($grants as $g)
        <div class="list-row"><span class="grow"><b>{{ $g->label }}</b><small>{{ collect([$g->reason, 'Given by '.($g->granter?->name ?? 'a removed account').' on '.$g->created_at->format('j M Y'), $g->expires_at ? 'Until '.$g->expires_at->format('j M Y, H:i') : 'No end date'])->filter()->implode(' · ') }}</small></span>
            <span class="badge {{ $g->state === 'Active' ? 'badge-ok' : 'badge-yellow' }}">{{ $g->state }}</span>
            @if($manage && $g->state === 'Active')<form method="POST" action="{{ route('admin.access.users.revoke', [$person, $g]) }}" data-confirm="Remove this access now?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>@endif</div>
        @empty<div class="empty">Nothing beyond the role. Add access here for a single record or a limited time.</div>@endforelse
        @if($manage && ! $person->isSuper())
        <form method="POST" action="{{ route('admin.access.users.grant', $person) }}" class="card-footer" id="grant">@csrf
            <div class="seg-pick" role="radiogroup" aria-label="Kind of access"><label class="pill"><input type="radio" name="kind" value="record" @checked(old('kind', 'record') === 'record')><span>One record</span></label><label class="pill"><input type="radio" name="kind" value="ability" @checked(old('kind') === 'ability')><span>A permission</span></label></div>
            <div class="form-grid" style="row-gap:0;margin-top:14px">
                <div class="form-group" data-kind="record"><label class="form-label" for="g-r">Client, project, contract, task or document</label><select class="form-control" id="g-r" name="record" data-picker><option value="">Search records</option>@foreach($records as $r)<option value="{{ $r['value'] }}">{{ $r['label'] }}</option>@endforeach</select><div class="form-hint">Shows this record to someone who only sees assigned ones. What they can do with it still depends on their role.</div></div>
                <div class="form-group" data-kind="ability"><label class="form-label" for="g-a">Permission</label><select class="form-control" id="g-a" name="ability"><option value="">Choose</option>@foreach(config('access.sections') as $key => $s)@php $mine = array_filter($s['actions'], fn ($a) => in_array("$key.$a", $abilities)); @endphp @if($mine)<optgroup label="{{ $s['label'] }}">@foreach($mine as $a)<option value="{{ $key }}.{{ $a }}">{{ $s['label'] }}: {{ strtolower(config("access.actions.$a")) }}</option>@endforeach</optgroup>@endif @endforeach</select></div>
                <div class="form-group"><label class="form-label" for="g-e">Ends (optional, Pakistan time)</label><input class="form-control" id="g-e" type="datetime-local" name="expires_at"></div>
                <div class="form-group"><label class="form-label" for="g-w">Reason (optional)</label><input class="form-control" id="g-w" name="reason" maxlength="255"></div>
            </div><button class="btn btn-primary">Give access</button></form>
        @endif
    </section>
</div>
<div class="work-side">
    @if($manage)
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="settings"/> Actions</div></div><div class="card-body stack">
        <form method="POST" action="{{ route('admin.access.users.link', $person) }}">@csrf<button class="btn btn-ghost">Create password link</button></form>
        <form method="POST" action="{{ route('admin.access.users.sessions', $person) }}" data-confirm="Sign {{ $person->name }} out on every device?">@csrf @method('DELETE')<button class="btn btn-ghost">Sign out everywhere</button></form>
        @foreach(['active' => 'Activate', 'suspended' => 'Suspend', 'inactive' => 'Deactivate'] as $k => $l)@if($person->status !== $k)
        <form method="POST" action="{{ route('admin.access.users.status', $person) }}" @if($k !== 'active') data-confirm="{{ $l }} {{ $person->name }}? They are signed out at once. Their history is kept." @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $k }}"><button class="btn {{ $k === 'active' ? 'btn-primary' : 'btn-ghost' }}">{{ $l }}</button></form>@endif @endforeach
    </div></section>
    @endif
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="smartphone"/> Signed in now</div></div>
        @forelse($sessions as $s)<div class="list-row"><span class="grow"><b>{{ implode(' on ', \App\Support\Presences::agent((string) $s->user_agent)) }}</b><small>{{ collect([$s->ip_address, $s->since ? 'since '.\Carbon\Carbon::parse($s->since)->format('j M, H:i') : null, 'active '.\Carbon\Carbon::createFromTimestamp($s->last_activity)->diffForHumans()])->filter()->implode(' · ') }}</small></span>@if($manage)<form method="POST" action="{{ route('admin.access.users.session', [$person, $s->key]) }}" data-confirm="Sign {{ $person->name }} out on this device?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Sign out</button></form>@endif</div>@empty<div class="empty">Not signed in on any device.</div>@endforelse</section>
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="clock"/> Access history</div></div>
        @forelse($history as $h)<div class="list-row"><span class="grow"><b>{{ $what[$h->action] ?? $h->action }}</b><small>{{ collect([$h->created_at->format('j M Y, H:i'), $h->ip, $h->action === 'denied' ? $h->subject_label : null])->filter()->implode(' · ') }}</small></span></div>@empty<div class="empty">Nothing recorded yet.</div>@endforelse</section>
</div>
</div>
@endsection
@section('scripts')<script>(function(){var f=document.getElementById('grant');if(!f)return;function s(){f.querySelectorAll('[data-kind]').forEach(function(x){x.hidden=x.dataset.kind!==f.elements.kind.value})}f.addEventListener('change',s);s()})()</script>@endsection
