@extends('admin.ops.layout')
@section('title', 'Live Activity')
@section('content')
<div class="page-actions"><p>Who has this dashboard open right now. It covers only this dashboard, never other websites or a person's computer.</p></div>
<div id="live" data-url="{{ route('admin.monitoring.data') }}" data-people="{{ auth()->user()->allowed('access.view') ? route('admin.access.users.index').'/people/' : '' }}">
    <div class="fin-cards">
        <div class="fin-card is-main"><span>Online</span><b data-n="online"></b><small>Active in the last {{ config('ops.presence.away') / 60 }} minutes</small></div>
        <div class="fin-card"><span>Away</span><b data-n="away"></b><small>Open, but not in use</small></div>
        <div class="fin-card"><span>Offline</span><b data-n="offline"></b><small>Dashboard is closed</small></div>
        <div class="fin-card"><span>Open sessions</span><b data-n="sessions"></b><small>Browsers signed in and connected</small></div>
    </div>
    <div class="alert alert-danger" id="live-error" role="alert" hidden><x-icon name="alert" :size="17"/> The connection was lost. These are the last details received; trying again.</div>
    <div class="fin-grid">
        <section class="card"><div class="card-head"><div class="card-title"><x-icon name="users"/> Team</div><span class="muted live-at" id="live-at" aria-live="polite"></span></div><div id="live-people"></div></section>
        <section class="card"><div class="card-head"><div class="card-title"><x-icon name="activity"/> Recent activity</div></div>
            <div class="ask"><select class="form-control" id="live-who" aria-label="Show activity of"><option value="">Everyone</option>@foreach($people as $p)<option value="{{ $p->id }}" @selected($who === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div id="live-feed"></div>@can('audit.view')<div class="card-footer"><a class="btn btn-ghost btn-sm" href="{{ route('admin.audit.index') }}">Open the audit log</a></div>@endcan</section>
    </div>
</div>
<script type="application/json" id="live-data">{!! json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
