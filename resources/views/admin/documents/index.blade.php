@extends('admin.layouts.app')
@section('title', $meta['plural'])
@section('styles')<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/documents.css') }}">@endsection
@php
    $type = $meta['key'];
    $count = fn ($status = null) => (int) ($status ? $summary->where('status', $status) : $summary)->sum('n');
    $amounts = fn ($status) => $summary->where('status', $status)->filter(fn ($r) => $r->amount > 0)->map(fn ($r) => $r->currency.' '.number_format((float) $r->amount, fmod((float) $r->amount, 1) ? 2 : 0))->values();
    $total = $count();
    $peak = max(1, $months->max('n'));
    $filtered = collect($filters)->filter()->isNotEmpty();
    $tone = ['paid' => 'badge-ok', 'accepted' => 'badge-ok', 'issued' => 'badge-ok', 'final' => 'badge-ok', 'unpaid' => 'badge-red', 'declined' => 'badge-red', 'pending' => 'badge-warn', 'partial' => 'badge-purple', 'sent' => 'badge-purple'];
    $me = auth()->user(); $may = fn ($a) => $me->allowed("$type.$a") && ($a === 'delete' || $a === 'edit' || $sensitive); $priced = $meta['priced'] && $sensitive;
    $collect = $type === 'invoice' && $me->allowed('income.create');
    $picks = fn ($d) => $type === 'invoice' ? Arr::except($meta['statuses'], ['partial', 'paid']) : $meta['statuses'];
    $locked = fn ($d) => $type === 'invoice' && ((float) $d->received || (float) $d->adjusted);
    $money = fn ($d) => $d->currency.' '.number_format((float) $d->total, 2);
@endphp
@section('banner')
@include('admin.documents.nav')
<div class="doc-title">
    <a href="{{ route('admin.dashboard') }}" class="round-btn" aria-label="Back to dashboard"><x-icon name="arrow-left" :size="18"/></a>
    <div class="grow"><h1>{{ $meta['plural'] }}</h1><p>Create, track and download every {{ strtolower($meta['label']) }} in one place.</p></div>
    @if($may('create'))<a href="{{ route('admin.documents.create', $type) }}" class="btn btn-primary doc-create"><x-icon name="plus" :size="18" :stroke="2.2"/> Create {{ $meta['label'] }}</a>@endif
</div>
@endsection
@section('content')
<div class="doc-cards">
    <div class="doc-card">
        <span>Total {{ strtolower($meta['plural']) }}</span><b>{{ number_format($total) }}</b>
        <div class="minibars" role="img" aria-label="Created per month: {{ $months->map(fn ($m) => $m['label'].' '.$m['n'])->implode(', ') }}">@foreach($months as $m)<i title="{{ $m['label'] }}: {{ $m['n'] }}"><u style="height:{{ $m['n'] ? max(8, $m['n'] / $peak * 100) : 3 }}%"></u><s>{{ $m['label'] }}</s></i>@endforeach</div>
    </div>
    @foreach($meta['cards'] as $status)
    @php $n = $count($status); $share = $total ? round($n / $total * 100) : 0; @endphp
    <a class="doc-card {{ $loop->first ? 'is-main' : '' }}" href="{{ route('admin.documents.index', [$type, 'status' => $status]) }}#list">
        <span>{{ $meta['statuses'][$status] }}</span><b>{{ number_format($n) }}</b>
        @if($priced)<div class="doc-amounts">@forelse($amounts($status)->take(3) as $amount)<em>{{ $amount }}</em>@empty<em class="none">No amount yet</em>@endforelse</div>@endif
        <div class="meter" role="img" aria-label="{{ $share }}% of all"><i style="width:{{ $share }}%"></i></div><small>{{ $share }}% of all {{ strtolower($meta['plural']) }}</small>
    </a>
    @endforeach
</div>

<section class="doc-dark" id="open">
    <div class="doc-open">
        <h2>{{ $meta['open_label'] }}</h2>
        @forelse($open as $d)
        <button type="button" class="open-row {{ $loop->first ? 'on' : '' }}" data-open="{{ $d->id }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
            <span class="open-av">{{ mb_strtoupper(mb_substr($d->client_name ?: '?', 0, 1)) }}</span>
            <span class="grow"><b>{{ $d->number }}</b><small>{{ $d->is_overdue ? 'Overdue '.trans_choice('{1} 1 day|[2,*] :count days', (int) $d->due_date->diffInDays(today())) : ($d->due_date ? 'Due '.$d->due_date->format('j M') : $d->issue_date?->format('j M Y')) }}</small></span>
            <span class="open-pill">{{ $meta['statuses'][$d->status] }}</span>
            @if($priced)<span class="open-sum">{{ $locked($d) ? $d->currency.' '.number_format($d->balance, 2) : $money($d) }}</span>@endif
        </button>
        @empty
        <div class="open-none"><x-icon name="badge-check" :size="30"/><b>Nothing waiting</b><span>{{ $total ? 'You are up to date.' : 'Create your first '.strtolower($meta['label']).' to see it here.' }}</span></div>
        @endforelse
    </div>
    <div class="doc-detail">
        @forelse($open as $d)
        <div data-detail="{{ $d->id }}" @if(!$loop->first) hidden @endif>
            <div class="det-top">
                <div><small>{{ $meta['label'] }}</small><b>{{ $d->number }}</b></div>
                <div><small>{{ $type === 'internship' ? 'Student' : 'Client' }}</small><b>{{ $d->client_name }}</b>@if(!empty($d->data['client_company']))<span>{{ $d->data['client_company'] }}</span>@endif</div>
                <div><small>{{ $d->due_date ? $meta['due_label'] : 'Date' }}</small><b>{{ ($d->due_date ?? $d->issue_date)?->format('j M Y') }}</b></div>
            </div>
            @if($sensitive)<div class="det-items">
                @foreach(array_slice($d->data['items'] ?? [], 0, 3) as $item)
                <div><b>{{ number_format((float) ($item['qty'] ?? 0) * (float) ($item['price'] ?? 0), 2) }}</b><span>{{ $item['name'] ?? 'Item' }}</span></div>
                @endforeach
                @if($meta['priced'])<a href="{{ route('admin.documents.edit', [$type, $d]) }}" class="det-add"><x-icon name="plus" :size="18"/> {{ count($d->data['items'] ?? []) > 3 ? (count($d->data['items']) - 3).' more' : 'Add item' }}</a>
                @else<div style="grid-column:1/-1"><span>{{ Str::limit($d->data['subject'] ?? $d->title ?? 'No subject', 120) }}</span></div>@endif
            </div>@else<div class="det-items"><div style="grid-column:1/-1"><span>You can follow the status here. The contents are limited to people who may view sensitive information.</span></div></div>@endif
            <div class="det-foot">
                @if($priced)<div><small>Total</small><b>{{ $money($d) }}</b></div>@if($locked($d))<div><small>Still open</small><b>{{ $d->currency }} {{ number_format($d->balance, 2) }}</b></div>@endif @endif
                <div class="row" style="margin-left:auto">
                    @if($sensitive)<a href="{{ route('admin.documents.edit', [$type, $d]) }}" class="det-ico" aria-label="Open"><x-icon name="{{ $may('edit') ? 'pen' : 'eye' }}" :size="17"/></a>@endif
                    @if($may('export'))<a href="{{ route('admin.documents.edit', [$type, $d, 'download' => 'pdf']) }}" class="det-ico" aria-label="Download PDF"><x-icon name="download" :size="17"/></a>@endif
                    @php $next = ['sent' => 'accepted', 'draft' => array_key_exists('sent', $meta['statuses']) ? 'sent' : $meta['cards'][0]][$d->status] ?? null; @endphp
                    @if($collect && in_array($d->status, \App\Models\Document::OPEN))<a class="det-main" data-allowed="1" href="{{ route('admin.finance.income.create', ['invoice' => $d->id]) }}">Record payment</a>@endif
                    @if($next && $may('edit'))<form method="POST" action="{{ route('admin.documents.status', [$type, $d]) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $next }}"><button class="det-main">Mark {{ strtolower($meta['statuses'][$next]) }}</button></form>@endif
                </div>
            </div>
        </div>
        @empty
        <div class="open-none light"><x-icon :name="$meta['icon']" :size="34"/><b>Select a {{ strtolower($meta['label']) }}</b><span>Its details show here.</span></div>
        @endforelse
    </div>
</section>

<div class="doc-tabs" id="list">
    @foreach(['' => 'All'] + $meta['statuses'] + ($type === 'invoice' ? ['overdue' => 'Overdue'] : []) as $key => $label)
    <a href="{{ route('admin.documents.index', [$type] + array_filter(array_merge($filters, ['status' => $key]))) }}#list" class="{{ ($filters['status'] ?? '') === (string) $key ? 'on' : '' }}">{{ $label }}</a>
    @endforeach
</div>
<form method="GET" class="doc-filters" action="#list">
    <label class="grow"><x-icon name="search" :size="16"/><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, name or title" aria-label="Search"></label>
    <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
    @if($meta['priced'])<select name="currency" aria-label="Currency"><option value="">Any currency</option>@foreach(config('documents.currencies') as $c)<option @selected(($filters['currency'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>@endif
    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date" title="From date"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date" title="To date">
    <button class="btn btn-primary">Filter</button>
    @if($filtered)<a href="{{ route('admin.documents.index', $type) }}#list" class="btn btn-ghost">Clear</a>@endif
</form>

<div class="card">
    @forelse($documents as $d)
    <div class="list-row">
        <span class="note-ico"><x-icon :name="$meta['icon']" :size="18"/></span>
        <a class="grow" @if($sensitive) href="{{ route('admin.documents.edit', [$type, $d]) }}" @endif><b>{{ $d->number }}<span class="muted" style="font-weight:500">&ensp;{{ $d->client_name }}</span></b><small>{{ collect([$d->issue_date?->format('j M Y'), $d->title, $me->allowed('projects.view') ? $d->project?->name : null, $d->is_overdue ? 'Overdue since '.$d->due_date->format('j M') : null, $priced && $d->status === 'partial' ? $d->currency.' '.number_format($d->balance, 2).' still open' : null])->filter()->implode(' · ') }}</small></a>
        @if($priced)<b class="doc-sum">{{ $money($d) }}</b>@endif
        @if(! $may('edit') || $locked($d))<span class="badge {{ $tone[$d->status] ?? 'badge-yellow' }}">{{ $meta['statuses'][$d->status] }}</span>@else<form method="POST" action="{{ route('admin.documents.status', [$type, $d]) }}">@csrf @method('PATCH')<select name="status" class="status-pick badge {{ $tone[$d->status] ?? 'badge-yellow' }}" onchange="this.form.requestSubmit()" aria-label="Status of {{ $d->number }}">@foreach($picks($d) as $k => $l)<option value="{{ $k }}" @selected($d->status === $k)>{{ $l }}</option>@endforeach</select></form>@endif
        <div class="row" style="gap:6px;flex-wrap:nowrap">
            @if($type === 'invoice' && $d->status !== 'draft' && $me->allowed('income.view'))<a class="icon-btn" data-allowed="1" href="{{ route('admin.finance.income.invoice', $d) }}" aria-label="Payments on {{ $d->number }}" title="Payments"><x-icon name="dollar" :size="16"/></a>@endif
            @if($may('export'))<a class="icon-btn" href="{{ route('admin.documents.edit', [$type, $d, 'download' => 'pdf']) }}" aria-label="Download {{ $d->number }} as PDF" title="PDF"><x-icon name="download" :size="16"/></a>@endif
            @if($may('create'))<form method="POST" action="{{ route('admin.documents.duplicate', [$type, $d]) }}">@csrf<button class="icon-btn" aria-label="Duplicate {{ $d->number }}" title="Duplicate"><x-icon name="copy" :size="16"/></button></form>@endif
            @if($may('delete'))<form method="POST" action="{{ route('admin.documents.destroy', [$type, $d]) }}" data-confirm="Delete {{ $d->number }}?">@csrf @method('DELETE')<button class="icon-btn danger" aria-label="Delete {{ $d->number }}" title="Delete"><x-icon name="trash" :size="16"/></button></form>@endif
        </div>
    </div>
    @empty
    <div class="empty"><x-icon :name="$meta['icon']" :size="36"/><b>{{ $filtered ? 'Nothing matches these filters' : 'No '.strtolower($meta['plural']).' yet' }}</b>
        @if($filtered)<a href="{{ route('admin.documents.index', $type) }}#list" class="btn btn-ghost">Clear filters</a>@elseif($may('create'))<a href="{{ route('admin.documents.create', $type) }}" class="btn btn-primary">Create {{ strtolower($meta['label']) }}</a>@endif</div>
    @endforelse
</div>
<div class="pagination-wrap">{{ $documents->links() }}</div>
@endsection
@section('scripts')
<script>document.querySelectorAll('[data-open]').forEach(function(b){b.onclick=function(){document.querySelectorAll('[data-open]').forEach(function(x){x.classList.toggle('on',x===b);x.setAttribute('aria-pressed',x===b)});document.querySelectorAll('[data-detail]').forEach(function(d){d.hidden=d.dataset.detail!==b.dataset.open});if(innerWidth<961)document.querySelector('.doc-detail').scrollIntoView({behavior:'smooth',block:'nearest'})}})</script>
@endsection
