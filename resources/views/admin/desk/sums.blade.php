{{-- Amounts per currency; currencies are never added together --}}
@if(! $sensitive)<b>Hidden</b>@elseif($sums->isEmpty())<b>None</b>@else @foreach($sums as $c => $x)<b>{{ \App\Support\Finance::show($c, $x) }}</b>@endforeach @endif
