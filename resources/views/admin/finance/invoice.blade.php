@extends('admin.finance.layout')
@section('title', 'Payments on '.$invoice->number)
@section('content')
@php $d = $invoice; $m = fn ($v) => \App\Support\Finance::show($d->currency, $v); $me = auth()->user(); $draft = $d->status === 'draft'; $due = (float) $d->total + (float) $d->adjusted; $share = $due > 0 ? min(100, round($d->received / $due * 100)) : 0; @endphp
<div class="page-actions"><a class="btn btn-ghost" href="{{ route('admin.finance.receivables') }}"><x-icon name="arrow-left" :size="16"/> Receivables</a><div class="row">@if($me->allowed('invoice.view') && $me->allowed('invoice.sensitive'))<a class="btn btn-ghost" data-allowed="1" href="{{ route('admin.documents.edit', ['invoice', $d]) }}"><x-icon name="receipt" :size="16"/> Open invoice</a>@endif @if(! $draft && $d->balance > 0)@can('income.create')<a class="btn btn-primary" href="{{ route('admin.finance.income.create', ['invoice' => $d->id]) }}"><x-icon name="plus" :size="16"/> Record payment</a>@endcan @endif</div></div>
@if($draft)<div class="alert alert-success"><x-icon name="info" :size="17"/> This invoice is a draft. Issue it before recording money on it.</div>@endif
<div class="fin-cards">
    <div class="fin-card"><span>{{ $d->client_name }}</span><b>{{ $m($due) }}</b><small>{{ (float) $d->adjusted ? 'Invoice '.$m($d->total).', notes '.$m($d->adjusted) : 'Invoice total' }}</small></div>
    <div class="fin-card"><span>Received</span><b>{{ $m($d->received) }}</b><small>{{ $share }}% of the invoice</small></div>
    <div class="fin-card is-main"><span>Outstanding</span><b>{{ $m($d->balance) }}</b><small>{{ config('documents.types.invoice.statuses')[$d->status] }}</small></div>
    <div class="fin-card"><span>Due</span><b class="{{ $d->is_overdue ? 'bad' : '' }}">{{ $d->due_date?->format('j M Y') ?? 'No date' }}</b><small>{{ $d->is_overdue ? trans_choice('{1} 1 day late|[2,*] :count days late', (int) $d->due_date->diffInDays(today())) : ($d->status === 'paid' ? 'Paid '.$d->paid_at?->format('j M Y') : 'Issued '.$d->issue_date?->format('j M Y')) }}</small></div>
</div>
<div class="fin-grid"><div class="fin-stack">
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="dollar"/> Payments</div></div>
        @forelse($d->allocations as $a) @php $p = $a->payment; $off = $a->removed_at || $p->voided_at; @endphp<a class="list-row {{ $off ? 'is-void' : '' }}" href="{{ route('admin.finance.income.show', $p) }}"><span class="grow"><b>{{ $p->number }}{{ $p->kind === 'refund' ? ', refund' : '' }}</b><small>{{ collect([$p->date->format('j M Y'), $p->account->name, $p->reference, $p->voided_at ? 'Cancelled' : ($a->removed_at ? 'Taken off' : null)])->filter()->implode(' · ') }}</small></span><span class="sum">{{ $p->kind === 'refund' ? '−' : '+' }} {{ $m($a->amount) }}</span></a>
        @empty<div class="empty">Nothing received yet.</div>@endforelse</section>
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="file-text"/> Credit notes, debit notes and write-offs</div></div>
        @forelse($d->adjustments as $n)<div class="list-row {{ $n->voided_at ? 'is-void' : '' }}"><span class="grow"><b>{{ \App\Models\InvoiceAdjustment::KINDS[$n->kind] }} {{ $n->number }}</b><small>{{ $n->date->format('j M Y') }} · {{ $n->reason }}{{ $n->voided_at ? ' · Cancelled' : '' }}</small></span><span class="sum">{{ $n->kind === 'debit' ? '+' : '−' }} {{ $m($n->amount) }}</span>@if(! $n->voided_at)@can('income.edit')@include('admin.finance.cancel', ['url' => route('admin.finance.income.note.void', $n), 'label' => 'Cancel '.$n->number])@endcan @endif</div>
        @empty<div class="empty">None.</div>@endforelse</section>
</div><div class="fin-stack">
    @if(! $draft)@can('income.edit')
    <details class="card box"><summary>Add a note or write-off</summary><form method="POST" action="{{ route('admin.finance.income.note', $d) }}">@csrf<div class="card-body">
        <div class="form-group"><label class="form-label" for="n-k">Kind</label><select class="form-control" id="n-k" name="kind"><option value="credit">Credit note: the client owes less</option><option value="debit">Debit note: the client owes more</option><option value="write_off">Write-off: will not be paid</option></select></div>
        <div class="form-group"><label class="form-label" for="n-a">Amount in {{ $d->currency }}{{ $tax > 0 ? ', including tax' : '' }}</label><input class="form-control" id="n-a" type="number" step="0.01" min="0.01" name="amount" required></div>
        <div class="form-group"><label class="form-label" for="n-d">Date</label><input class="form-control" id="n-d" type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
        <div class="form-group" style="margin:0"><label class="form-label" for="n-r">Reason</label><input class="form-control" id="n-r" name="reason" required maxlength="255"></div></div><div class="card-footer"><button class="btn btn-primary">Save</button></div></form></details>
    @if((float) $d->received > 0)<details class="card box"><summary>Refund the client</summary><form method="POST" action="{{ route('admin.finance.income.invoice.refund', $d) }}" data-currency="{{ $d->currency }}">@csrf<div class="card-body">@include('admin.finance.pay-fields', ['currency' => $d->currency, 'reason' => true])</div><div class="card-footer"><button class="btn btn-primary">Refund</button></div></form></details>@endif
    @endcan @endif
</div></div>
@endsection
