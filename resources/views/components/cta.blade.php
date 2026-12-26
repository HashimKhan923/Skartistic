@props(['key', 'text', 'label' => 'Start a Project', 'href' => null, 'eyebrow' => null, 'audit' => false])
<section class="section section-cta">
  <div class="container">
    <div class="cta-block reveal">
      <div class="cta-glow1"></div><div class="cta-glow2"></div>
      <div class="cta-corner tl"></div><div class="cta-corner tr"></div><div class="cta-corner bl"></div><div class="cta-corner br"></div>
      @if($eyebrow)<div class="cta-eyebrow">{{ $eyebrow }}</div>@endif
      <h2>{{ \App\Support\Headings::html($key) }}</h2>
      <p>{{ $text }}</p>
      <div class="cta-btns">
        <a href="{{ $href ?? route('contact') }}" class="btn-primary"><span>{{ $label }}</span><x-icon name="arrow-right" size="16" stroke="2"/></a>
        @if($audit)<a href="{{ route('free-audit') }}" class="btn-ghost">Free Audit <span class="arr">→</span></a>@endif
      </div>
    </div>
  </div>
</section>
