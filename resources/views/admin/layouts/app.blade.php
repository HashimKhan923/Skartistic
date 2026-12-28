<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') | SK Admin</title>
    @include('admin.layouts.head')
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/admin.css') }}">
    @yield('styles')
</head>
<body>
<div id="curtain" aria-hidden="true"><div class="cu-cols"><i></i><i></i><i></i><i></i><i></i></div><div class="cu-label"></div></div>
<div id="cur-dot"></div><div id="cur-ring"></div>
<div id="spb"></div>
<div class="sidebar-scrim" id="sidebar-scrim"></div>

{{-- SIDEBAR --}}
@php
    $adminUser = auth()->user();
    $inbox = $adminUser->allowed('messages.view');
    $unread = $inbox ? \App\Models\Contact::genuine()->where('is_read', false)->count() : 0;
    $newLeads = $inbox ? \App\Models\AuditLead::genuine()->where('is_read', false)->count() : 0;
    $waiting = $adminUser->allowed('approvals.approve') ? \App\Models\Approval::where('status', 'pending')->count() : 0;
    $docs = fn ($type) => ['route' => 'admin.documents.index', 'params' => $type, 'is' => 'admin.documents.*', 'when' => request()->route('type') === $type];
    $work = fn ($module) => ['route' => 'admin.work.index', 'params' => $module, 'is' => 'admin.work.*', 'when' => request()->route('module') === $module];
    $menu = [
        'Main' => [
            ['Dashboard', 'grid', 'route' => 'admin.dashboard', 'is' => 'admin.dashboard'],
            ['Notifications', 'bell', 'route' => 'admin.notices.index', 'is' => 'admin.notices.*'],
            ['Assistant', 'sparkle', 'route' => 'admin.assistant.index', 'is' => 'admin.assistant.*'],
            ['View Website', 'globe', 'route' => 'home', 'is' => '-', 'new' => true],
        ],
        'Inbox' => [
            ['Messages', 'mail', 'route' => 'admin.contacts.index', 'is' => 'admin.contacts.*', 'badge' => $unread],
            ['Audit Leads', 'search', 'route' => 'admin.audit-leads.index', 'is' => 'admin.audit-leads.*', 'badge' => $newLeads],
        ],
        'Business' => [
            ['Clients', 'users'] + $work('clients'),
            ['Projects', 'folder'] + $work('projects'),
            ['Tasks', 'check-square'] + $work('tasks'),
        ],
        'Documents' => [
            ['Invoices', 'receipt'] + $docs('invoice'),
            ['Proposals', 'file-text'] + $docs('proposal'),
            ['Quotations', 'calculator'] + $docs('quotation'),
            ['Letterheads', 'mail'] + $docs('letterhead'),
            ['Internship Letters', 'graduation-cap'] + $docs('internship'),
            ['A4 Design', 'image', 'route' => 'admin.documents.designs', 'is' => 'admin.documents.designs'],
        ],
        'Email' => [
            ['Campaigns', 'megaphone', 'route' => 'admin.email.campaigns.index', 'is' => 'admin.email.campaigns.*'],
            ['Email Contacts', 'users', 'route' => 'admin.email.contacts.index', 'is' => 'admin.email.contacts.*'],
            ['Email Templates', 'layers', 'route' => 'admin.email.templates.index', 'is' => 'admin.email.templates.*'],
            ['Client Emails', 'mail', 'route' => 'admin.clientmail.index', 'is' => 'admin.clientmail.*'],
            ['Mailbox & Automation', 'server', 'route' => 'admin.email.mailboxes.index', 'is' => 'admin.email.mailboxes.*'],
        ],
        'Services Desk' => [
            ['Maintenance', 'server', 'route' => 'admin.contracts.index', 'is' => 'admin.contracts.*'],
            ['Renewals', 'refresh', 'route' => 'admin.renewals.index', 'is' => 'admin.renewals.*'],
            ['Outsourcing', 'handshake', 'route' => 'admin.engagements.index', 'is' => 'admin.engagements.*'],
            ['Third Parties', 'building', 'route' => 'admin.finance.vendors.index', 'is' => 'admin.finance.vendors.*'],
        ],
        'Development' => [
            ['Bugs', 'bug', 'route' => 'admin.bugs.index', 'is' => 'admin.bugs.*'],
            ['Releases', 'rocket', 'route' => 'admin.releases.index', 'is' => 'admin.releases.*'],
        ],
        'Knowledge' => [
            ['Knowledge Base', 'book', 'route' => 'admin.knowledge.index', 'is' => 'admin.knowledge.*'],
        ],
        'Finance' => [
            ['Finance Overview', 'trending', 'route' => 'admin.finance.home', 'is' => 'admin.finance.home'],
            ['Accounts', 'wallet', 'route' => 'admin.finance.accounts.index', 'is' => ['admin.finance.accounts.*', 'admin.finance.transfer.*']],
            ['Ledger', 'book', 'route' => 'admin.finance.ledger.index', 'is' => ['admin.finance.ledger.*', 'admin.finance.journal.*']],
            ['Income', 'dollar', 'route' => 'admin.finance.income.index', 'is' => 'admin.finance.income.*'],
            ['Receivables', 'clock', 'route' => 'admin.finance.receivables', 'is' => 'admin.finance.receivables'],
            ['Expenses', 'cart', 'route' => 'admin.finance.expenses.index', 'is' => 'admin.finance.expenses.*'],
            ['Payables', 'calendar', 'route' => 'admin.finance.payables', 'is' => 'admin.finance.payables'],
            ['Team Payments', 'user', 'route' => 'admin.finance.team.index', 'is' => 'admin.finance.team.*'],
            ['Budgets', 'target', 'route' => 'admin.finance.budgets.index', 'is' => 'admin.finance.budgets.*'],
            ['Fixed Assets', 'package', 'route' => 'admin.finance.assets.index', 'is' => 'admin.finance.assets.*'],
            ['Legal & Tax', 'lock', 'route' => 'admin.finance.compliance.index', 'is' => 'admin.finance.compliance.*'],
            ['Reports', 'bars', 'route' => 'admin.finance.reports.index', 'is' => 'admin.finance.reports.*'],
        ],
        'Homepage' => [
            ['Announcement Bar', 'megaphone', 'route' => 'admin.announcements.index', 'is' => 'admin.announcements.*'],
            ['Section Headings', 'type', 'route' => 'admin.headings.index', 'is' => 'admin.headings.*'],
            ['Client Logos', 'building', 'route' => 'admin.client-logos.index', 'is' => 'admin.client-logos.*'],
            ['Verified & Partners', 'badge-check', 'route' => 'admin.trust.index', 'is' => 'admin.trust.*'],
            ['Quote Builder', 'sliders', 'route' => 'admin.quote', 'is' => 'admin.quote'],
        ],
        'Content' => [
            ['Pages', 'file', 'route' => 'admin.pages.index', 'is' => 'admin.pages.*'],
            ['Services', 'layers', 'route' => 'admin.services.index', 'is' => 'admin.services.*'],
            ['Technology Logos', 'cpu', 'route' => 'admin.technologies.index', 'is' => 'admin.technologies.*'],
            ['About Us', 'landmark', 'route' => 'admin.about', 'is' => 'admin.about'],
            ['Blog Posts', 'pen', 'route' => 'admin.blog.index', 'is' => 'admin.blog.*'],
            ['Team Members', 'user-plus', 'route' => 'admin.team.index', 'is' => 'admin.team.*'],
            ['Testimonials', 'star', 'route' => 'admin.testimonials.index', 'is' => 'admin.testimonials.*'],
            ['FAQs', 'help', 'route' => 'admin.faqs.index', 'is' => 'admin.faqs.*'],
            ['Pricing Plans', 'tag', 'route' => 'admin.pricing.index', 'is' => 'admin.pricing.*'],
            ['Compare Plans', 'columns', 'route' => 'admin.compare', 'is' => 'admin.compare'],
            ['Careers', 'briefcase', 'route' => 'admin.careers.index', 'is' => 'admin.careers.*'],
            ['Portfolio', 'palette', 'route' => 'admin.portfolio.index', 'is' => 'admin.portfolio.*'],
            ['Gallery', 'images', 'route' => 'admin.gallery.index', 'is' => 'admin.gallery.*'],
        ],
        'Growth' => [
            ['Analytics', 'chart', 'route' => 'admin.analytics', 'is' => 'admin.analytics'],
            ['SEO Manager', 'compass', 'route' => 'admin.seo.index', 'is' => 'admin.seo.*'],
            ['Media Library', 'image', 'route' => 'admin.media.index', 'is' => 'admin.media.*'],
        ],
        'Team & Security' => [
            ['Notification Rules', 'sliders', 'route' => 'admin.automation.rules.index', 'is' => 'admin.automation.rules.*'],
            ['Integrations', 'link', 'route' => 'admin.integrations.index', 'is' => 'admin.integrations.*'],
            ['System Health', 'server', 'route' => 'admin.automation.health', 'is' => 'admin.automation.health'],
            ['Team Access', 'users', 'route' => 'admin.access.users.index', 'is' => 'admin.access.*'],
            ['Approvals', 'shield', 'route' => 'admin.approvals.index', 'is' => 'admin.approvals.*', 'badge' => $waiting],
            ['Live Activity', 'activity', 'route' => 'admin.monitoring.index', 'is' => 'admin.monitoring.*'],
            ['Audit Log', 'eye', 'route' => 'admin.audit.index', 'is' => 'admin.audit.*'],
            ['Backups', 'database', 'route' => 'admin.backups.index', 'is' => 'admin.backups.*'],
        ],
        'Customize' => [
            ['General Settings', 'settings', 'route' => 'admin.settings', 'is' => 'admin.settings'],
            ['My Profile', 'user', 'route' => 'admin.profile', 'is' => 'admin.profile'],
        ],
    ];
    $menu = array_filter(array_map(fn ($links) => array_filter($links, fn ($l) => $l['route'] === 'home' || \App\Support\Access::opens($adminUser, $l['route'], $l['params'] ?? [])), $menu));
    // Buttons a person cannot use are hidden by admin.js; the server refuses them either way
    $here = $adminUser->isSuper() ? null : \App\Support\Access::needed(request());
    $section = $here ? Str::before($here[0], '.') : null;
    $cannot = $section ? array_values(array_filter(['create', 'edit', 'delete', 'upload'], fn ($a) => in_array($a, config("access.sections.$section.actions")) && ! $adminUser->allowed("$section.$a"))) : [];
@endphp
<aside class="sidebar" id="sidebar" data-lenis-prevent aria-label="Admin menu">
    <div class="sidebar-top">
        <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
            @php $adminLogo = \App\Models\Setting::get('site_logo'); @endphp
            @if($adminLogo)<img src="{{ asset($adminLogo) }}" alt="SK Artistic">@else<span class="brand-name">SK ARTISTIC</span>@endif
            <span class="brand-sub">Admin Panel</span>
        </a>
        <button type="button" class="side-toggle" id="side-toggle" aria-label="Collapse menu" aria-expanded="true"><x-icon name="sidebar" :size="18"/></button>
        <button type="button" class="side-close" id="side-close" aria-label="Close menu"><x-icon name="x" :size="18"/></button>
    </div>
    <nav class="sidebar-nav">
        @foreach($menu as $group => $links)
        <div class="nav-section" data-group="{{ $group }}">
            <button type="button" class="nav-group" aria-expanded="true">{{ $group }} <x-icon name="chevron-down" :size="13" :stroke="2.2"/></button>
            <div class="nav-links">
            @foreach($links as $link)
            @php $on = request()->routeIs($link['is']) && ($link['when'] ?? true); @endphp
            <a href="{{ route($link['route'], $link['params'] ?? []) }}" class="nav-item {{ $on ? 'active' : '' }}" title="{{ $link[0] }}" @if($on) aria-current="page" @endif @if(!empty($link['new'])) target="_blank" rel="noopener" @endif>
                <span class="nav-item-icon"><x-icon :name="$link[1]" :size="18"/></span>
                <span class="nav-label">{{ $link[0] }}</span>
                @if(!empty($link['badge']))<span class="nav-badge">{{ $link['badge'] }}</span>@endif
            </a>
            @endforeach
            </div>
        </div>
        @endforeach
    </nav>
    <div class="sidebar-footer">
        <a href="{{ route('admin.profile') }}" class="sidebar-user" title="My profile">
            <span class="user-avatar">@if($adminUser->avatar)<img src="{{ asset('storage/'.$adminUser->avatar) }}" alt="">@else{{ strtoupper(substr($adminUser->name ?? 'A', 0, 1)) }}@endif</span>
            <span class="user-meta">
                <span class="user-name">{{ $adminUser->name ?? 'Admin' }}</span>
                <span class="user-role">{{ $adminUser->designation ?: ($adminUser->accessRole?->name ?? 'Administrator') }}</span>
            </span>
        </a>
        <form method="POST" action="{{ route('admin.logout') }}" data-label="Signing out…">
            @csrf
            <button type="submit" class="sign-out" title="Sign out"><x-icon name="logout" :size="16"/> <span>Sign Out</span></button>
        </form>
    </div>
</aside>

{{-- TOPBAR --}}
<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="menu-btn" id="menu-btn" aria-label="Open menu" aria-expanded="false" aria-controls="sidebar"><x-icon name="menu" :size="18" :stroke="2"/></button>
        <div class="breadcrumbs">Admin Panel / <b>@yield('title', 'Dashboard')</b></div>
        <div class="top-search" id="top-search" role="search">
            <x-icon name="search" :size="16" :stroke="2"/>
            <input type="search" id="top-search-input" placeholder="Search anything" aria-label="Search the admin panel" autocomplete="off" data-url="{{ route('admin.search') }}">
            <div class="top-search-results" id="top-search-results" hidden data-lenis-prevent></div>
        </div>
    </div>
    <div class="topbar-right">
        <button type="button" class="round-btn search-open" id="search-open" aria-label="Search"><x-icon name="search" :size="17" :stroke="2"/></button>
        <div class="bell" id="bell" data-url="{{ route('admin.notifications') }}" data-notices="{{ route('admin.notices.index') }}">
            <button type="button" class="round-btn" id="bell-btn" aria-label="Notifications" aria-expanded="false"><x-icon name="bell" :size="18"/><span class="bell-dot" id="bell-dot" hidden></span></button>
            <div class="bell-panel" id="bell-panel" hidden data-lenis-prevent>
                <div class="bell-head"><b>Notifications</b><button type="button" id="bell-read">Mark all as read</button></div>
                <div class="bell-list" id="bell-list"><div class="bell-empty">Loading…</div></div>
                <a class="bell-all" href="{{ route('admin.notices.index') }}">See all and settings</a>
            </div>
        </div>
        <button type="button" class="theme-btn" id="theme-btn" aria-label="Switch colour theme">
            <svg class="i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
            <svg class="i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        </button>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="view-site-btn" aria-label="View website"><x-icon name="arrow-up-right" :size="15" :stroke="2.2"/> <span>View Site</span></a>
    </div>
</header>

{{-- MAIN --}}
<main class="main" data-pulse="{{ route('admin.pulse') }}" data-cannot="{{ implode(' ', $cannot) }}">
    <div class="content">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @hasSection('banner')
        @yield('banner')
        @else
        <div class="page-banner" id="page-banner">
            <div class="banner-tag">Admin Panel</div>
            <h1>@yield('title', 'Dashboard')</h1>
        </div>
        @endif
        @if(session('success'))
        <div class="alert alert-success" role="status"><span class="alert-ico"><x-icon name="check" :size="16" :stroke="2.6"/></span> {{ session('success') }}</div>
        @endif
        @if(session('error'))
        <div class="alert alert-danger" role="alert"><x-icon name="alert" :size="17"/> {{ session('error') }}</div>
        @endif
        @if($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach($errors->all() as $e)<div><x-icon name="alert" :size="16"/> {{ $e }}</div>@endforeach
        </div>
        @endif
        @yield('content')
    </div>
</main>

@foreach(['mail', 'search', 'receipt', 'check-square', 'folder', 'users', 'layers', 'pen', 'palette', 'file', 'file-text', 'user', 'calculator', 'graduation-cap', 'plus', 'check', 'x', 'copy', 'trash', 'clock', 'alert', 'activity', 'badge-check', 'shield', 'wallet', 'handshake', 'dollar', 'target', 'lock', 'server', 'refresh', 'bug', 'rocket', 'database', 'book', 'megaphone'] as $sprite)
<template id="ic-{{ $sprite }}"><x-icon :name="$sprite" :size="17"/></template>
@endforeach
<script src="{{ \App\Support\Asset::url('js/admin.js') }}"></script>
@include('admin.layouts.foot')
@yield('scripts')
</body>
</html>
