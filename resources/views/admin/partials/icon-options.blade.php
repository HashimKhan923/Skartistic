@php $picked = filled($cur ?? null) ? \App\Support\Icons::name($cur, '') : ''; @endphp
<option value="">Automatic icon</option>@foreach(\App\Support\Icons::names() as $ico)<option value="{{ $ico }}" @selected($picked === $ico)>{{ ucfirst(str_replace('-', ' ', $ico)) }}</option>@endforeach
