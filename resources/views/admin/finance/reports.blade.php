@extends('admin.finance.layout')
@section('title', 'Reports')
@section('content')
<p class="fin-note">Each report opens on screen with a date filter{{ auth()->user()->allowed('finance.export') ? ' and can be downloaded as PDF or Excel' : '' }}. Amounts in different currencies are never added together.</p>
<div class="cols">@foreach(collect($reports)->chunk((int) ceil(count($reports) / 2)) as $half)<div class="card">@foreach($half as $k => [$t, $d])<a class="list-row" href="{{ route('admin.finance.reports.show', $k) }}"><span class="note-ico"><x-icon name="chart" :size="18"/></span><span class="grow"><b>{{ $t }}</b><small>{{ $d }}</small></span><x-icon name="chevron-right" :size="16"/></a>@endforeach</div>@endforeach</div>
@endsection
