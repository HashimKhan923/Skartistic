@extends('admin.finance.layout')
@section('title', 'Fixed assets')
@section('content')
@php $f = $filters; $gone = ($f['show'] ?? '') === 'gone'; @endphp
<div class="page-actions"><p>Laptops, cameras, furniture and other things the company owns and uses for a long time.</p>@can('assets.create')<a class="btn btn-primary" href="{{ route('admin.finance.assets.create') }}"><x-icon name="plus" :size="16"/> Add asset</a>@endcan</div>
<div class="fin-bar"><div class="fin-tabs"><a class="chip-link {{ $gone ? '' : 'on' }}" href="{{ route('admin.finance.assets.index') }}">In use</a><a class="chip-link {{ $gone ? 'on' : '' }}" href="{{ route('admin.finance.assets.index', ['show' => 'gone']) }}">Sold or retired</a></div><form method="GET">@if($gone)<input type="hidden" name="show" value="gone">@endif<input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Name, category or serial" aria-label="Search"><button class="btn btn-ghost btn-sm">Search</button></form></div>
<div class="card">@forelse($assets as $a)<a class="list-row" href="{{ route('admin.finance.assets.show', $a) }}"><span class="note-ico"><x-icon name="package" :size="18"/></span><span class="grow"><b>{{ $a->name }}</b><small>{{ collect([$a->category, $a->serial, $a->holder ? 'With '.$a->holder->name : null, config('finance.conditions')[$a->condition], $a->warranty_until ? 'Warranty '.($a->warranty_until->lt(today()) ? 'ended ' : 'until ').$a->warranty_until->format('j M Y') : null])->filter()->implode(' · ') }}</small></span><span class="sum">{{ $gone ? 'Off the books' : \App\Support\Finance::show($a->currency, $a->value) }}</span></a>
    @empty<div class="empty"><x-icon name="package" :size="36"/><b>{{ array_filter($f) ? 'Nothing here' : 'No assets yet' }}</b></div>@endforelse</div>
<div class="pagination-wrap">{{ $assets->links() }}</div>
@endsection
