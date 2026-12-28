{{-- Date filter. $keep: other filters to carry along; $currencies: show the currency switch --}}
@php $keep = array_filter($keep ?? []); $cur = isset($currencies) ? ['currency' => $currency] : []; @endphp
<div class="fin-bar">
    <div class="fin-tabs" role="group" aria-label="Date range">
        @foreach(\App\Support\Period::OPTIONS as $k => $l) @if($k !== 'custom')<a class="chip-link {{ $period->key === $k ? 'on' : '' }}" href="{{ request()->url() }}?{{ http_build_query($keep + $cur + ['period' => $k]) }}" @if($period->key === $k) aria-current="true" @endif>{{ $l }}</a>@endif @endforeach
    </div>
    <form method="GET">
        @foreach($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input type="hidden" name="period" value="custom">
        <input class="form-control" type="date" name="from" value="{{ $period->from->toDateString() }}" aria-label="From" required><input class="form-control" type="date" name="to" value="{{ $period->to->toDateString() }}" aria-label="To" required>
        @if($cur)<input type="hidden" name="currency" value="{{ $currency }}">@endif
        <button class="btn btn-ghost btn-sm">Apply</button>
    </form>
    @if($cur && count($currencies) > 1)<div class="fin-tabs" role="group" aria-label="Currency">@foreach($currencies as $c)<a class="chip-link {{ $c === $currency ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['currency' => $c]) }}">{{ $c }}</a>@endforeach</div>@endif
</div>
