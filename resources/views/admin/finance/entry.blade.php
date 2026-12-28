@extends('admin.finance.layout')
@section('title', $entry->number)
@section('content')
@php $me = auth()->user(); $link = fn ($label, $url, $may) => $may ? '<a href="'.e($url).'" style="color:var(--p-text);font-weight:600">'.e($label).'</a>' : e($label);
    $facts = array_filter([
        'Description' => e($entry->description), 'Date' => $entry->date->format('j M Y'), 'Type' => e(config('finance.types')[$entry->type] ?? $entry->type), 'Method' => e(config('finance.methods')[$entry->method] ?? ''), 'Reference' => e($entry->reference),
        'Invoice' => $entry->document ? $link($entry->document->number, route('admin.finance.income.invoice', $entry->document_id), $me->allowed('income.view')) : null,
        'Payment' => $entry->payment ? ($entry->payment->kind === 'out' ? e($entry->payment->number) : $link($entry->payment->number, route('admin.finance.income.show', $entry->payment_id), $me->allowed('income.view'))) : null,
        'Expense' => $entry->expense ? $link($entry->expense->number, $entry->expense->activityUrl(), $entry->expense->isVisibleTo($me)) : null,
        'Client' => e($entry->client?->name), 'Project' => e($entry->project?->name), 'Vendor' => e($entry->vendor?->name), 'Team member' => e($entry->user?->name),
        'Notes' => nl2br(e($entry->notes)), 'Recorded by' => e($entry->creator?->name ?? 'The system'), 'Recorded on' => $entry->created_at->format('j M Y, H:i'),
        'Reverses' => $entry->reverses ? $link($entry->reverses->number, route('admin.finance.ledger.show', $entry->reverses_id), true) : null,
        'Reversed by' => $entry->reversal ? $link($entry->reversal->number, route('admin.finance.ledger.show', $entry->reversal), true) : null,
    ]); @endphp
<div class="page-actions"><a class="btn btn-ghost" href="{{ route('admin.finance.ledger.index') }}"><x-icon name="arrow-left" :size="16"/> Ledger</a>@if($entry->reversal)<span class="badge badge-red">Reversed</span>@elseif($entry->reverses_id)<span class="badge badge-yellow">Reversal</span>@endif</div>
<div class="fin-grid">
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="book"/> Debits and credits</div></div>
        <table class="fin-table"><thead><tr><th>Account</th><th>Kind</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>
        @foreach($entry->lines as $l)<tr><td>{{ $l->account->label }}</td><td>{{ $l->account->kind ? config('finance.kinds')[$l->account->kind] : ucfirst($l->account->group) }}</td><td class="num">{{ (float) $l->debit ? $l->currency.' '.number_format($l->debit, 2) : '' }}</td><td class="num">{{ (float) $l->credit ? $l->currency.' '.number_format($l->credit, 2) : '' }}</td></tr>@endforeach
        @foreach($entry->lines->groupBy('currency') as $c => $g)<tr class="grand"><td>Total {{ $c }}</td><td></td><td class="num">{{ number_format($g->sum('debit'), 2) }}</td><td class="num">{{ number_format($g->sum('credit'), 2) }}</td></tr>@endforeach</tbody></table></section>
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="info"/> Details</div></div><div class="card-body"><dl class="facts">@foreach($facts as $k => $v)<div><dt>{{ $k }}</dt><dd>{!! $v !!}</dd></div>@endforeach</dl></div>
        @if(! $entry->reversal && ! $entry->reverses_id)@can('finance.edit')
        @if($entry->is_linked)<div class="card-footer">This belongs to the record above. Correct or cancel it there and the ledger follows.</div>
        @else<form class="card-footer file-add" style="grid-template-columns:minmax(0,1fr) auto" method="POST" action="{{ route('admin.finance.ledger.reverse', $entry) }}" data-confirm="Reverse {{ $entry->number }}? A new entry will cancel it out. Both stay visible.">@csrf<input class="form-control" name="reason" placeholder="Why is it reversed?" aria-label="Reason" required maxlength="255"><button class="btn btn-danger">Reverse</button></form>@endif
        @endcan @endif</section>
</div>
@endsection
