@extends('admin.finance.layout')
@section('title', 'Check '.$account->name)
@section('content')
<p class="fin-note">Take the bank statement, enter its closing balance and tick every transaction that appears on it. When the difference is none, the account matches.</p>
<form method="POST" action="{{ route('admin.finance.accounts.reconcile.store', $account) }}" data-reconcile data-start="{{ $start }}" class="card">@csrf
    <div class="card-body form-grid" style="padding-bottom:0;row-gap:0">
        <div class="form-group"><label class="form-label" for="r-date">Statement date <span class="req">*</span></label><input class="form-control" id="r-date" type="date" name="statement_date" value="{{ old('statement_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="form-group"><label class="form-label" for="r-bal">Statement balance in {{ $account->currency }} <span class="req">*</span></label><input class="form-control" id="r-bal" type="number" step="0.01" name="statement_balance" value="{{ old('statement_balance') }}" required inputmode="decimal"></div>
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="r-notes">Notes</label><input class="form-control" id="r-notes" name="notes" value="{{ old('notes') }}" maxlength="255"></div>
    </div>
    <div class="card-head" style="border-top:1px solid var(--a-line)"><div class="card-title">Transactions not checked yet</div>@if($lines->count())<button type="button" class="btn btn-ghost btn-sm" data-all>Tick all</button>@endif</div>
    @forelse($lines as $l) @php $net = $l->debit - $l->credit; @endphp
    <label class="pick-line"><input type="checkbox" name="lines[]" value="{{ $l->id }}" data-net="{{ $net }}" @checked(in_array($l->id, old('lines', [])))><span class="grow"><b style="font-size:14.5px;font-weight:600">{{ $l->entry->user_id && ! auth()->user()->allowed('teampay.view') ? 'Team payment' : $l->entry->description }}</b><br><small class="muted">{{ $l->entry->date->format('j M Y') }} · {{ $l->entry->number }}</small></span><span class="sum">{{ $net < 0 ? '−' : '+' }} {{ number_format(abs($net), 2) }}</span></label>
    @empty<div class="empty">Everything in this account has been checked.</div>@endforelse
    <div class="card-footer row between sticky-save"><div class="sums"><span>Ticked balance <b data-sum></b></span><span>Difference <b data-gap></b></span></div><div class="row"><a class="btn btn-ghost" href="{{ route('admin.finance.accounts.show', $account) }}">Back</a><button class="btn btn-primary" data-save disabled>Finish check</button></div></div>
</form>
@endsection
