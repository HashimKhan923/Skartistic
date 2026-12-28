@extends('admin.finance.layout')
@section('title', $account->name)
@section('content')
@php $m = fn ($v) => \App\Support\Finance::show($account->currency, $v); @endphp
<div class="page-actions"><a class="btn btn-ghost" href="{{ route('admin.finance.accounts.index') }}"><x-icon name="arrow-left" :size="16"/> All accounts</a>
    <div class="row">@can('finance.edit')<a class="btn btn-primary" href="{{ route('admin.finance.accounts.reconcile', $account) }}"><x-icon name="check-square" :size="16"/> Check against a statement</a>@endcan</div></div>
@include('admin.finance.period')
<div class="fin-cards">
    <div class="fin-card is-main"><span>Balance today</span><b>{{ $m($balance) }}</b><small>{{ config('finance.kinds')[$account->kind] }}{{ $account->is_active ? '' : ', closed' }}</small></div>
    <div class="fin-card"><span>At the start</span><b>{{ $m($before) }}</b><small>{{ $period->from->format('j M Y') }}</small></div>
    <div class="fin-card"><span>In</span><b>{{ $m($in) }}</b><small>{{ $period->label() }}</small></div>
    <div class="fin-card"><span>Out</span><b>{{ $m($out) }}</b><small>At the end: {{ $m($before + $in - $out) }}</small></div>
</div>
<section class="card" style="margin-bottom:20px"><div class="card-head"><div class="card-title"><x-icon name="file-text"/> Statement</div></div>
    @if($lines->isEmpty())<div class="empty">No transactions in this period.</div>@else
    <table class="fin-table"><thead><tr><th>Date</th><th>Description</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th><th>Checked</th></tr></thead><tbody>
    @foreach($lines as $l) @php $running += $l->debit - $l->credit; $e = $l->entry; $hidden = $e->user_id && ! auth()->user()->allowed('teampay.view'); @endphp
    <tr><td style="white-space:nowrap">{{ $e->date->format('j M Y') }}</td><td>@if($hidden)Team payment @else<a href="{{ route('admin.finance.ledger.show', $e) }}">{{ $e->description }}</a>@endif<br><small class="muted">{{ collect([$e->number, $hidden ? null : $e->reference, $e->client?->name])->filter()->implode(' · ') }}</small></td><td class="num">{{ (float) $l->debit ? number_format($l->debit, 2) : '' }}</td><td class="num">{{ (float) $l->credit ? number_format($l->credit, 2) : '' }}</td><td class="num"><b>{{ number_format($running, 2) }}</b></td><td>@if($l->reconciliation_id)<span class="badge badge-ok">Yes</span>@endif</td></tr>@endforeach
    </tbody></table>@endif</section>
<div class="pagination-wrap" style="margin-bottom:20px">{{ $lines->links() }}</div>
<div class="cols">
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="check-square"/> Statement checks</div></div>
        @forelse($checks as $c)<div class="list-row"><span class="grow"><b>{{ $c->statement_date->format('j M Y') }}</b><small>{{ collect([$m($c->statement_balance), $c->creator?->name, $c->notes])->filter()->implode(' · ') }}</small></span>@if($loop->first)@can('finance.edit')<form method="POST" action="{{ route('admin.finance.accounts.unreconcile', $c) }}" data-confirm="Undo this check? Its transactions become unchecked again.">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Undo</button></form>@endcan @endif</div>
        @empty<div class="empty">Not checked against a bank statement yet.</div>@endforelse</section>
    @can('finance.edit')<details class="card box" @if($errors->any()) open @endif><summary><x-icon name="settings" :size="18"/> Account details</summary><form method="POST" action="{{ route('admin.finance.accounts.update', $account) }}">@csrf @method('PUT')<div class="card-body">@include('admin.finance.account-fields')</div><div class="card-footer"><button class="btn btn-primary">Save account</button></div></form></details>@endcan
</div>
@endsection
