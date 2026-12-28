@extends('admin.layouts.app')
@section('title', 'Dashboard')

@section('styles')
<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/dashboard.css') }}">
@endsection

@section('banner')
<section class="hello">
    <svg class="hello-lines" viewBox="0 0 600 200" preserveAspectRatio="xMaxYMid slice" aria-hidden="true"><path d="M180 210C320 190 340 60 620 30M220 220C370 200 390 90 640 70M270 230C420 210 450 120 660 110"/></svg>
    <div class="hello-main">
        <h1><span id="hello-word">Welcome</span>, {{ auth()->user()->name }}</h1>
        <p>Here is what is happening with your business today.</p>
    </div>
    <div class="hello-time">
        <span><x-icon name="calendar" :size="17"/> <b id="hello-date">{{ now()->format('l, j F Y') }}</b></span>
        <span class="hello-clock"><x-icon name="clock" :size="17"/> <b id="hello-clock">--:--</b><em id="live-tag">Live</em></span>
    </div>
    <a href="{{ route('admin.profile') }}" class="hello-avatar" aria-label="My profile">
        @if(auth()->user()->avatar)<img src="{{ asset('storage/'.auth()->user()->avatar) }}" alt="">@else<x-icon name="user" :size="26"/>@endif
    </a>
</section>
@endsection

@section('content')
<nav class="quick" aria-label="Quick actions">
    @foreach([
        ['Create Invoice', 'receipt', route('admin.documents.create', 'invoice'), ['invoice.create', 'invoice.sensitive']],
        ['Create Quotation', 'calculator', route('admin.documents.create', 'quotation'), ['quotation.create', 'quotation.sensitive']],
        ['Create Proposal', 'file-text', route('admin.documents.create', 'proposal'), ['proposal.create', 'proposal.sensitive']],
        ['Add Client', 'user-plus', route('admin.work.create', 'clients'), ['clients.create']],
        ['Create Project', 'folder', route('admin.work.create', 'projects'), ['projects.create']],
        ['Add Task', 'check-square', route('admin.work.create', 'tasks'), ['tasks.create']],
        ['Manage Website', 'globe', route('admin.pages.index'), ['pages.view']],
    ] as [$label, $icon, $url, $needs])
    @can($needs[0]) @can($needs[1] ?? $needs[0])<a href="{{ $url }}"><x-icon :name="$icon" :size="17"/> {{ $label }}</a>@endcan @endcan
    @endforeach
</nav>

<div class="dash" id="dash" data-url="{{ route('admin.dashboard.data') }}">
    <div class="dash-error" id="dash-error" data-new="{{ auth()->user()->allowed('projects.create') ? 1 : 0 }}" role="alert" hidden><x-icon name="alert" :size="17"/> <span>Live figures could not be refreshed. Showing the last ones received.</span> <button type="button" class="btn btn-ghost btn-sm" id="dash-retry">Try again</button></div>

    <section class="kpis" aria-label="Business overview">
        @foreach([
            ['clients', 'Total clients', 'users', route('admin.work.index', 'clients')],
            ['active', 'Active projects', 'folder', route('admin.work.index', ['projects', 'status' => 'active'])],
            ['completed', 'Completed projects', 'badge-check', route('admin.work.index', ['projects', 'status' => 'completed'])],
            ['tasks', 'Pending tasks', 'check-square', route('admin.work.index', ['tasks', 'status' => 'open'])],
            ['invoices', 'Invoices', 'receipt', route('admin.documents.index', 'invoice')],
            ['unpaid', 'Unpaid invoices', 'alert', route('admin.documents.index', 'invoice').'#open'],
            ['quotations', 'Quotations', 'calculator', route('admin.documents.index', 'quotation')],
            ['unread', 'Unread messages', 'mail', route('admin.contacts.index')],
        ] as [$key, $label, $icon, $url])
        @can(['clients' => 'clients', 'active' => 'projects', 'completed' => 'projects', 'tasks' => 'tasks', 'invoices' => 'invoice', 'unpaid' => 'invoice', 'quotations' => 'quotation', 'unread' => 'messages'][$key].'.view')
        <a href="{{ $url }}" class="kpi">
            <span class="kpi-ico"><x-icon :name="$icon" :size="20"/></span>
            <span class="kpi-n" data-stat="{{ $key }}">{{ number_format($initial['stats'][$key]) }}</span>
            <span class="kpi-l">{{ $label }}</span>
            <x-icon name="arrow-up-right" :size="15" class="kpi-go"/>
        </a>
        @endcan
        @endforeach
    </section>

    <div class="filterbar" @if(! $initial['analytics'] && $initial['money'] === null) hidden @endif>
        <div class="seg" role="group" aria-label="Date range" id="range">
            @foreach(['7d' => '7 days', '30d' => '30 days', '90d' => '90 days', '12m' => '12 months', 'custom' => 'Custom'] as $key => $label)
            <button type="button" data-range="{{ $key }}" aria-pressed="{{ $key === '30d' ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <form class="custom-range" id="custom-range" hidden>
            <input type="date" name="from" class="form-control" aria-label="From" required value="{{ now()->subDays(29)->toDateString() }}" max="{{ now()->toDateString() }}">
            <span>to</span>
            <input type="date" name="to" class="form-control" aria-label="To" required value="{{ now()->toDateString() }}">
            <button class="btn btn-primary btn-sm">Apply</button>
        </form>
        <span class="updated" id="updated" aria-live="polite"></span>
    </div>

    <div class="dash-main">
        @if($initial['analytics'])
        <section class="panel span2">
            <header><h2><x-icon name="chart" :size="19"/> Website analytics</h2><a href="{{ route('admin.analytics') }}">View all</a></header>
            <div class="metrics" id="metrics"></div>
            <div class="chart" id="views-chart"></div>
        </section>
        @endif
        @if($initial['activity'] !== null)
        <section class="panel">
            <header><h2><x-icon name="activity" :size="19"/> Recent activity</h2></header>
            <div id="activity" class="feed"></div>
        </section>
        @endif

        @if($initial['money'] !== null)
        <section class="panel span2">
            <header><h2><x-icon name="wallet" :size="19"/> Financial overview</h2><div class="seg small" id="currency" role="group" aria-label="Currency"></div></header>
            <div id="money"></div>
        </section>
        @endif
        <section class="panel">
            <header><h2><x-icon name="bell" :size="19"/> Notifications</h2></header>
            <div id="notes" class="feed"><div class="empty">Loading…</div></div>
        </section>

        @if($initial['projects'] !== null)
        <section class="panel">
            <header><h2><x-icon name="folder" :size="19"/> Recent projects</h2><a href="{{ route('admin.work.index', 'projects') }}">View all</a></header>
            <div id="projects"></div>
        </section>
        @endif
        <section class="panel">
            <header><h2><x-icon name="calendar" :size="19"/> Deadlines</h2>@if(auth()->user()->allowed('tasks.view') || auth()->user()->allowed('projects.view'))<a href="{{ route('admin.work.index', auth()->user()->allowed('tasks.view') ? 'tasks' : 'projects') }}">View all</a>@endif</header>
            <div id="deadlines"></div>
        </section>
        @if($initial['system'])
        <section class="panel">
            <header><h2><x-icon name="server" :size="19"/> System overview</h2><span class="badge" id="site-badge">Checking</span></header>
            <div class="site-line"><b>{{ parse_url(route('home'), PHP_URL_HOST) }}</b><span id="site-ms"></span></div>
            <ul class="checks" id="checks"></ul>
        </section>
        @endif

        @if($initial['ops'])
        <section class="panel">
            <header><h2><x-icon name="code" :size="19"/> Team and development</h2></header>
            <div id="ops" class="rows"></div>
        </section>
        @endif

        @if($initial['analytics'])
        <section class="panel span2">
            <header><h2><x-icon name="trending" :size="19"/> Most visited pages</h2></header>
            <div id="top"></div>
        </section>
        @endif
        @if($initial['content'])
        <section class="panel">
            <header><h2><x-icon name="layers" :size="19"/> Published content</h2></header>
            <div id="content-list" class="rows"></div>
        </section>
        @endif
    </div>
</div>
<script type="application/json" id="dash-data">{!! json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection

@section('scripts')
<script src="{{ \App\Support\Asset::url('js/dashboard.js') }}"></script>
@endsection
