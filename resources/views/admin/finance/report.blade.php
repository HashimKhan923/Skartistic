@extends('admin.finance.layout')
@section('title', $report['title'])
@section('content')
@php $dated = ! Str::startsWith($report['when'], 'As of'); $currency = $report['currency']; $q = array_filter(['currency' => $currency] + ($dated ? ['period' => $period->key, 'from' => $period->key === 'custom' ? $period->from->toDateString() : null, 'to' => $period->key === 'custom' ? $period->to->toDateString() : null] : []));
    $cell = fn ($v, $type) => $v === null || $v === '' ? '' : match ($type) { 'money' => is_numeric($v) ? number_format((float) $v, 2) : $v, default => $v }; @endphp
<div class="page-actions"><a class="btn btn-ghost" href="{{ route('admin.finance.reports.index') }}"><x-icon name="arrow-left" :size="16"/> All reports</a>@can('finance.export')<div class="row"><a class="btn btn-ghost" data-no-curtain href="{{ route('admin.finance.reports.export', [$report['key'], 'xlsx'] + $q) }}"><x-icon name="download" :size="16"/> Excel</a><a class="btn btn-primary" data-no-curtain href="{{ route('admin.finance.reports.export', [$report['key'], 'pdf'] + $q) }}"><x-icon name="download" :size="16"/> PDF</a></div>@endcan</div>
@if($dated)@include('admin.finance.period')
@elseif(count($currencies) > 1)<div class="fin-bar"><div class="fin-tabs">@foreach($currencies as $c)<a class="chip-link {{ $c === $currency ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['currency' => $c]) }}">{{ $c }}</a>@endforeach</div></div>@endif
<section class="card"><div class="card-head"><div class="card-title">{{ $report['when'] }}, amounts in {{ $currency }}</div></div>
    @if(! $report['rows'])<div class="empty"><b>Nothing to report</b>There are no {{ $currency }} records for this report{{ $dated ? ' in this period' : '' }}.</div>@else
    <table class="fin-table"><thead><tr>@foreach($report['cols'] as [$l, $t])<th class="{{ $t === 'text' ? '' : 'num' }}">{{ $l }}</th>@endforeach</tr></thead><tbody>
    @foreach($report['rows'] as $row) @php $cells = $row['cells'] ?? $row; @endphp<tr class="{{ $row['style'] ?? '' }}">@foreach($report['cols'] as $i => [$l, $t])<td class="{{ $t === 'text' ? '' : 'num' }} {{ $t === 'money' && is_numeric($cells[$i] ?? null) && $cells[$i] < 0 ? 'bad' : '' }}">{{ $cell($cells[$i] ?? null, $t) }}</td>@endforeach</tr>@endforeach</tbody></table>@endif
    @if($report['note'])<div class="card-footer">{{ $report['note'] }}</div>@endif</section>
@endsection
