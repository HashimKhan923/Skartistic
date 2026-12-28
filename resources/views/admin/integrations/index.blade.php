@extends('admin.notices.layout')
@section('title', 'Integrations')
@section('content')
@php $states = \App\Support\Integrations::STATES; @endphp
<div class="page-actions"><p>The outside services this dashboard works with. The status comes from what last really happened.</p></div>
@foreach($groups as $name => $services)<div class="card"><div class="card-head"><div class="card-title">{{ $name }}</div></div>
    @foreach($services as $key => $s)<div class="list-row"><span class="note-ico"><x-icon :name="$s['icon']" :size="18"/></span><a class="grow" href="{{ isset($s['route']) ? route($s['route']) : route('admin.integrations.show', $key) }}"><b>{{ $s['name'] }}</b><small>{{ $s['text'] }}</small>
        @if(! empty($s['ok']))<small>Last worked {{ $s['ok']->format('j M Y, H:i') }}</small>@endif @if($s['state'] === 'bad' && ! empty($s['error']))<small class="nt-err">{{ $s['error_at']?->format('j M, H:i') }}: {{ $s['error'] }}</small>@endif</a><span class="badge {{ $states[$s['state']][1] }}">{{ $states[$s['state']][0] }}</span></div>@endforeach</div>@endforeach
@endsection
