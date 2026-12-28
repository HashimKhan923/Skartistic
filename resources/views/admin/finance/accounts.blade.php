@extends('admin.finance.layout')
@section('title', 'Accounts')
@section('content')
@php $show = fn ($c, $v) => \App\Support\Finance::show($c, $v); @endphp
<div class="page-actions"><p>Bank, cash and wallet accounts. Balances come from the ledger. Never write bank passwords or online banking logins here.</p>
    @can('finance.create')<div class="row"><a class="btn btn-primary" data-allowed="1" href="{{ route('admin.finance.transfer.create') }}"><x-icon name="refresh" :size="16"/> Transfer</a><a class="btn btn-ghost" data-allowed="1" href="{{ route('admin.finance.journal.create') }}"><x-icon name="pen" :size="16"/> Manual entry</a></div>@endcan</div>
@can('finance.create')
<details class="card box" @if($accounts->isEmpty() || $errors->any()) open @endif><summary><x-icon name="plus" :size="18"/> Add an account</summary>
    <form method="POST" action="{{ route('admin.finance.accounts.store') }}">@csrf<div class="card-body">@include('admin.finance.account-fields', ['account' => new \App\Models\LedgerAccount(['kind' => 'bank', 'currency' => 'PKR'])])</div><div class="card-footer"><button class="btn btn-primary">Add account</button></div></form></details>
@endcan
<section class="card" style="margin-bottom:20px"><div class="card-head"><div class="card-title"><x-icon name="wallet"/> Your accounts</div></div>
    @forelse($accounts as $a)<a class="list-row" href="{{ route('admin.finance.accounts.show', $a) }}"><span class="note-ico"><x-icon :name="['bank' => 'landmark', 'cash' => 'dollar', 'wallet' => 'smartphone', 'other' => 'folder'][$a->kind]" :size="18"/></span><span class="grow"><b>{{ $a->name }}</b><small>{{ collect([config('finance.kinds')[$a->kind], $a->number, $a->is_active ? null : 'Closed'])->filter()->implode(' · ') }}</small></span><span class="sum {{ $a->balance < 0 ? 'bad' : '' }}">{{ $show($a->currency, $a->balance) }}</span></a>
    @empty<div class="empty"><x-icon name="wallet" :size="36"/><b>No accounts yet</b>Start with the accounts money really sits in, and the balance each had on a chosen day.</div>@endforelse</section>
<div class="cols">
    @foreach(['expense' => 'Expense categories', 'income' => 'Income categories'] as $group => $title)
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="tag"/> {{ $title }}</div></div>
        @foreach($categories[$group] ?? [] as $a)<div class="list-row" @if($a->parent_id) style="padding-left:48px" @endif><span class="grow"><b @if($a->parent_id) style="font-weight:500" @endif>{{ $a->name }}</b>@if(! $a->is_active)<small>Not in use</small>@endif</span>
            @if(! $a->key)@can('finance.edit')<details class="row-menu"><summary class="icon-btn" aria-label="Edit {{ $a->name }}"><x-icon name="pen" :size="16"/></summary><form method="POST" action="{{ route('admin.finance.categories.update', $a) }}">@csrf @method('PUT')<input class="form-control" name="name" value="{{ $a->name }}" required maxlength="120" aria-label="Name"><label class="form-check"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> In use</label><button class="btn btn-primary">Save</button></form></details>@endcan @endif</div>@endforeach
        @can('finance.edit')<form class="card-footer file-add" method="POST" action="{{ route('admin.finance.categories.store') }}">@csrf<input type="hidden" name="group" value="{{ $group }}"><input class="form-control" name="name" placeholder="New category" required maxlength="120" aria-label="New category"><select class="form-control" name="parent_id" aria-label="Under"><option value="">Main category</option>@foreach(($categories[$group] ?? collect())->whereNull('parent_id') as $p)<option value="{{ $p->id }}">Under {{ $p->name }}</option>@endforeach</select><button class="btn btn-ghost">Add</button></form>@endcan
    </section>
    @endforeach
</div>
<details class="card box" style="margin-top:20px"><summary><x-icon name="layers" :size="18"/> Accounts the system keeps</summary>
    @foreach($system as $a)<div class="list-row"><span class="grow"><b>{{ $a->name }}</b><small>{{ ucfirst($a->group) }}</small></span><span class="sum">{{ ($balances[$a->id] ?? collect())->filter(fn ($b) => abs($b->net) > 0.004)->map(fn ($b) => $show($b->currency, $a->group === 'asset' ? $b->net : -$b->net))->implode(' · ') ?: '0.00' }}</span></div>@endforeach</details>
@endsection
