@extends('admin.finance.layout')
@section('title', 'Ledger')
@section('content')
@php $f = $filters; @endphp
<div class="page-actions"><p>Every transaction, with equal debits and credits. Entries are never edited: a correction is a new entry that points to the old one.</p>
    @can('finance.create')<a class="btn btn-ghost" data-allowed="1" href="{{ route('admin.finance.journal.create') }}"><x-icon name="pen" :size="16"/> Manual entry</a>@endcan</div>
@include('admin.finance.period', ['keep' => $f])
<form method="GET" class="row filters" style="margin-bottom:18px">
    <input type="hidden" name="period" value="{{ $period->key }}">@if($period->key === 'custom')<input type="hidden" name="from" value="{{ $period->from->toDateString() }}"><input type="hidden" name="to" value="{{ $period->to->toDateString() }}">@endif
    <input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Description, reference or TXN number" aria-label="Search">
    <select class="form-control" name="type" aria-label="Type"><option value="">Any type</option>@foreach(config('finance.types') as $k => $l)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
    @foreach(['account' => ['Any account', $accounts, 'label'], 'client' => ['Any client', $clients, 'name'], 'project' => ['Any project', $projects, 'name']] as $k => [$any, $list, $col])<select class="form-control" name="{{ $k }}" aria-label="{{ $any }}" style="max-width:210px"><option value="">{{ $any }}</option>@foreach($list as $x)<option value="{{ $x->id }}" @selected((string) ($f[$k] ?? '') === (string) $x->id)>{{ $x->$col }}</option>@endforeach</select>@endforeach
    <button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.ledger.index') }}">Clear</a>@endif
</form>
<div class="card">
    @if($entries->isEmpty())<div class="empty"><x-icon name="book" :size="36"/><b>No transactions here</b>Try another period or clear the filters.</div>@else
    <table class="fin-table"><thead><tr><th>Date</th><th>Transaction</th><th>Type</th><th>Accounts</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>
    @foreach($entries as $e)<tr class="{{ $e->reversal || $e->reverses_id ? 'is-void' : '' }}"><td style="white-space:nowrap">{{ $e->date->format('j M Y') }}</td><td><a href="{{ route('admin.finance.ledger.show', $e) }}">{{ $e->description }}</a><br><small class="muted">{{ collect([$e->number, $e->client?->name, $e->project?->name, $e->vendor?->name ?? $e->user?->name, $e->reversal ? 'Reversed' : null])->filter()->implode(' · ') }}</small></td><td>{{ config('finance.types')[$e->type] ?? $e->type }}</td>
        <td>@foreach($e->lines as $l)<div style="white-space:nowrap">{{ $l->account->name }}</div>@endforeach</td><td class="num">@foreach($e->lines as $l)<div>{{ (float) $l->debit ? $l->currency.' '.number_format($l->debit, 2) : ' ' }}</div>@endforeach</td><td class="num">@foreach($e->lines as $l)<div>{{ (float) $l->credit ? $l->currency.' '.number_format($l->credit, 2) : ' ' }}</div>@endforeach</td></tr>@endforeach
    </tbody></table>@endif
</div>
<div class="pagination-wrap">{{ $entries->links() }}</div>
@endsection
