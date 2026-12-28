@extends('admin.finance.layout')
@section('title', 'Payables')
@section('content')
@php $f = $filters; $m = fn ($c, $v) => \App\Support\Finance::show($c, $v); @endphp
@include('admin.finance.money-tabs', ['side' => 'out'])
<p class="fin-note">Confirmed expenses that are not fully paid{{ auth()->user()->allowed('teampay.view') ? ', together with what is owed to the team' : '' }}.</p>
<div class="fin-cards">@foreach($totals as $t)<div class="fin-card {{ $loop->first ? 'is-main' : '' }}"><span>To pay in {{ $t->currency }}</span><b>{{ $m($t->currency, $t->open) }}</b><small>{{ $t->n }} {{ Str::plural('bill', $t->n) }}, {{ $m($t->currency, $t->late) }} overdue</small></div>@endforeach</div>
<form method="GET" class="row filters" style="margin-bottom:18px"><input class="form-control" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Payee, title or reference" aria-label="Search"><select class="form-control" name="status" aria-label="Status"><option value="">All open</option><option value="overdue" @selected(($f['status'] ?? '') === 'overdue')>Overdue</option></select><button class="btn btn-primary">Filter</button>@if(array_filter($f))<a class="btn btn-ghost" href="{{ route('admin.finance.payables') }}">Clear</a>@endif</form>
<div class="card">@if($expenses->isEmpty())<div class="empty"><x-icon name="badge-check" :size="36"/><b>{{ array_filter($f) ? 'Nothing matches these filters' : 'Nothing to pay' }}</b></div>@else
    <table class="fin-table"><thead><tr><th>Payee</th><th>For</th><th>Project</th><th class="num">Agreed</th><th class="num">Paid</th><th class="num">Outstanding</th><th>Due</th><th>Status</th></tr></thead><tbody>@foreach($expenses as $e)<tr><td><b>{{ $e->payee ?? 'No payee' }}</b></td><td><a href="{{ $e->activityUrl() }}">{{ $e->title }}</a><br><small class="muted">{{ $e->number }}</small></td><td>{{ $e->project?->name }}</td><td class="num">{{ $m($e->currency, $e->payable) }}</td><td class="num">{{ number_format($e->paid, 2) }}</td><td class="num"><b>{{ number_format($e->balance, 2) }}</b></td><td style="white-space:nowrap">{{ $e->due_date?->format('j M Y') ?? 'No date' }}</td><td><span class="badge {{ $e->status[1] }}">{{ $e->status[0] }}</span></td></tr>@endforeach</tbody></table>@endif</div>
<div class="pagination-wrap">{{ $expenses->links() }}</div>
@endsection
