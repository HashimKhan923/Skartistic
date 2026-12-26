@props(['key', 'fallback' => null, 'tag' => null, 'sub' => null, 'align' => 'left'])
@php $tagText = \App\Support\Headings::tag($key, $tag); @endphp
<div {{ $attributes->class(['sec-head', 'is-center' => $align === 'center', 'reveal']) }}>
  <div class="sec-head-txt">
    @if($tagText !== '')<div class="s-tag">{{ $tagText }}</div>@endif
    <h2 class="s-h">{{ \App\Support\Headings::html($key, $fallback) }}</h2>
    @if($sub)<p class="s-body">{{ $sub }}</p>@endif
  </div>
  @if($slot->isNotEmpty())<div class="sec-head-side">{{ $slot }}</div>@endif
</div>
