{{-- $crumbs: label => url for the levels between Home and this page --}}
@props(['key' => null, 'title' => null, 'crumb', 'crumbs' => [], 'sub' => null])
<div {{ $attributes->class('page-hero') }}>
  <div class="page-hero-grid"></div><div class="page-hero-orb"></div>
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="{{ route('home') }}">Home</a>@foreach($crumbs as $label => $url)<span class="sep">/</span><a href="{{ $url }}">{{ $label }}</a>@endforeach<span class="sep">/</span><span aria-current="page">{{ $crumb }}</span></nav>
    {{ $before ?? '' }}
    <h1>{{ $key ? \App\Support\Headings::html($key) : $title }}</h1>
    @if($sub)<p>{{ $sub }}</p>@endif
    {{ $slot }}
  </div>
</div>
