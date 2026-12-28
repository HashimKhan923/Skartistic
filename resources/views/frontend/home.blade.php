@extends('frontend.layouts.app')
@section('content')

{{-- ── HERO (Centered, Nyntax-style with animated cycling text) ── --}}
<style>
/* ── Hero Centered ── */
.hero-c {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 160px 40px 120px;
  position: relative;
  overflow: hidden;
  background: var(--void);
  max-width: 100%;
}
.hero-c-grid {
  position: absolute; inset: 0; pointer-events: none;
  -webkit-mask-image: linear-gradient(to bottom, #000 62%, transparent);
  mask-image: linear-gradient(to bottom, #000 62%, transparent);
  background-image:
    linear-gradient(rgba(var(--brand-rgb),.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(var(--brand-rgb),.055) 1px, transparent 1px);
  background-size: 60px 60px;
}
.hero-c-orb {
  position: absolute; top: 50%; left: 50%;
  transform: translate(-50%, -55%);
  width: 780px; height: 780px; border-radius: 50%;
  background: radial-gradient(circle, rgba(var(--accent-rgb),.11) 0%, rgba(var(--brand-rgb),.04) 45%, transparent 68%);
  filter: blur(90px); pointer-events: none;
  animation: orb-breathe 6s ease-in-out infinite;
}

/* Company badge */
.hero-trust {
  display: inline-flex; align-items: center; gap: 10px;
  background: rgba(var(--brand-rgb),.05); border: 1.5px solid rgba(var(--brand-rgb),.11);
  padding: 8px 20px; border-radius: 100px;
  margin-bottom: 40px; animation: fade-up .6s .1s both;
  position: relative; z-index: 2;
}
.hero-trust-txt { font-family: var(--font-ui); font-size: 13px; color: var(--text); font-weight: 600 }

/* Static headline */
.hero-static-line {
  font-family: var(--font-ui); font-weight: 700;
  font-size: clamp(1rem, 2.4vw, 1.75rem);
  color: var(--text); letter-spacing: -.3px; line-height: 1;
  margin-bottom: 10px; animation: fade-up .6s .22s both;
  position: relative; z-index: 2;
}

/* Animated word display */
.hero-ticker-wrap {
  margin-bottom: 36px;
  animation: fade-up .6s .34s both;
  position: relative; z-index: 2;
  width: 100%;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.hero-ticker-word {
  font-family: var(--font-ui); font-weight: 800;
  letter-spacing: -2px; line-height: 1.1;
  display: inline-block; text-align: center; padding: 4px 8px;
  white-space: nowrap; color: var(--accent);
}
@media (max-width: 640px) {
  .hero-c { padding: 130px 20px 110px }
    .device-section { padding: 0 16px 70px }
  .mock-card { padding: 10px; gap: 6px; border-radius: 10px }
  .mock-card-tag { font-size: 6px; letter-spacing: 1px; padding: 2px 6px }
  .mock-bar { height: 5px }
}
/* Nyntax letter spans — gradient applied per-letter so it actually renders */
.nt-chunk { display: inline-block; white-space: nowrap }
.nt-letter { display: inline-block; color: var(--brand) }
html[data-theme="dark"] .nt-letter { color: var(--accent) }
.nt-space { display: inline-block; width: .28em; -webkit-text-fill-color: transparent }

/* Subtext */
.hero-sub-c {
  font-size: clamp(15px, 1.5vw, 17px); font-weight:400;
  color: var(--muted); line-height: 1.8; max-width: 580px;
  margin: 0 auto 44px; animation: fade-up .6s .46s both;
  position: relative; z-index: 2;
}

/* Buttons */
.hero-c-btns {
  display: flex; align-items: center; justify-content: center;
  gap: 12px; flex-wrap: wrap;
  animation: fade-up .6s .58s both;
  position: relative; z-index: 2;
}
.btn-schedule {
  display: inline-flex; align-items: center; gap: 9px;
  background: var(--brand); color: #fff;
  font-family: var(--font-ui); font-size: 13px; font-weight: 600;
  letter-spacing: .2px; padding: 14px 28px; border-radius: 100px;
  border: none;
  transition: box-shadow .3s, transform .3s, background .3s;
}
.btn-schedule:hover { box-shadow: 0 8px 32px rgba(var(--brand-rgb),.28); transform: translateY(-2px); background: var(--brand2) }
.btn-contact-out {
  display: inline-flex; align-items: center; gap: 9px;
  background: transparent; color: var(--text);
  font-family: var(--font-ui); font-size: 13px; font-weight: 600;
  letter-spacing: .2px; padding: 13px 28px; border-radius: 100px;
  border: 1.5px solid rgba(var(--brand-rgb),.18);
  transition: all .25s;
}
.btn-contact-out:hover { border-color: var(--brand); color: var(--brand); background: rgba(var(--brand-rgb),.03) }

/* Scroll pill */
.hero-scroll-pill {
  position: absolute; bottom: 40px; left: 50%; transform: translateX(-50%);
  display: flex; flex-direction: column; align-items: center; gap: 8px;
  animation: fade-up .6s .8s both; z-index: 2;
}
.scroll-pill-ring {
  width: 22px; height: 36px;
  border: 1.5px solid rgba(var(--brand-rgb),.2); border-radius: 100px;
  display: flex; align-items: flex-start; justify-content: center; padding-top: 5px;
}
.scroll-pill-dot { width: 4px; height: 8px; background: var(--brand); border-radius: 100px; animation: sp-fall 1.7s ease-in-out infinite }
@keyframes sp-fall { 0%{transform:translateY(0);opacity:1} 75%{transform:translateY(14px);opacity:0} 100%{transform:translateY(0);opacity:0} }
.scroll-pill-lbl { font-family: var(--font-ui); font-size: 10px; letter-spacing: 3px; text-transform: uppercase; color: var(--dim) }
.hero-c-content { position: relative; z-index: 2; width: 100%; display: flex; flex-direction: column; align-items: center }
/* Floating skill chips (depth layer) */
.hero-chip {
  position: absolute; z-index: 1; display: none;
  font-family: var(--font-ui); font-size: 12px; font-weight: 600; white-space: nowrap;
  color: var(--accent); padding: 9px 16px; border-radius: 100px;
  background: rgba(var(--panel-rgb),.7); border: 1px solid rgba(var(--brand-rgb),.1);
  box-shadow: 0 10px 30px rgba(var(--brand-rgb),.1);
  backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
}
html.m-on .hero-chip { display: block }
@media (max-width: 1100px) { html.m-on .hero-chip { display: none } }
.hero-chip:nth-of-type(1) { top: 22%; left: 8% }
.hero-chip:nth-of-type(2) { top: 16%; right: 11% }
.hero-chip:nth-of-type(3) { top: 52%; left: 4% }
.hero-chip:nth-of-type(4) { top: 56%; right: 5% }
.hero-chip:nth-of-type(5) { bottom: 13%; left: 13% }
.hero-chip:nth-of-type(6) { bottom: 15%; right: 13% }
</style>

<section class="hero-c">
  <div class="hero-c-grid"></div>
  <div class="hero-c-orb"></div>
  @php
    $marqueeRaw  = $settings['marquee_words'] ?? 'Web Development,UI / UX Design,Mobile Apps,Brand Identity,Backend APIs,Motion Design,Graphic Design,Integrations';
    $marqueeList = array_values(array_filter(array_map('trim', explode(',', $marqueeRaw))));
  @endphp
  <div class="hero-chips" aria-hidden="true">
    @foreach(array_slice($marqueeList, 0, 6) as $chip)<span class="hero-chip">{{ $chip }}</span>@endforeach
  </div>
  <div class="hero-c-content">

  {{-- Company badge --}}
  <div class="hero-trust">
    <span class="status-dot" aria-hidden="true"></span>
    <span class="hero-trust-txt">{{ ($settings['hero_badge_text'] ?? '') ?: 'Creative Technology Company' }}</span>
  </div>

  {{-- Static headline --}}
  <h1 class="hero-static-line">{{ $settings['hero_line1'] ?? 'Transforming Visions Into' }}<span class="h1-more"> {{ trim(explode(',', $settings['hero_animated_words'] ?? 'Seamless Designs')[0]) }}</span></h1>

  {{-- Animated word display (Nyntax per-letter blur+fade) --}}
  <div class="hero-ticker-wrap" id="heroTicker" aria-hidden="true">
    <div class="hero-ticker-word" id="heroWord"></div>
  </div>

  {{-- Subheading --}}
  <p class="hero-sub-c">{{ $settings['hero_subtitle'] ?? "SK Artistic is where ideas turn into innovation. As a full-cycle design and development agency, we create digital products that unlock growth, elevate brands, and deliver unforgettable user experiences." }}</p>

  {{-- CTAs --}}
  <div class="hero-c-btns">
    <a href="{{ route('contact') }}" class="btn-schedule">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
      <span>{{ $settings['hero_btn1'] ?? 'Schedule a Meeting' }}</span>
    </a>
    <a href="{{ route('portfolio') }}" class="btn-contact-out">
      <span>{{ $settings['hero_btn2'] ?? 'Our Work' }}</span>
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
    </a>
  </div>

  </div>{{-- .hero-c-content --}}

  {{-- Scroll hint --}}
  <div class="hero-scroll-pill">
    <div class="scroll-pill-ring"><div class="scroll-pill-dot"></div></div>
    <span class="scroll-pill-lbl">Scroll</span>
  </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
  @php
    $animWordsRaw = $settings['hero_animated_words'] ?? 'Seamless Designs,Digital Creation,Innovative Ideas,Impactful Solutions';
    $animWordsArr = array_values(array_filter(array_map('trim', explode(',', $animWordsRaw))));
  @endphp
  var WORDS = @json($animWordsArr);
  var container = document.getElementById('heroWord');
  if (!container) return;

  var current = 0;
  if (!WORDS.length) return;

  /* Build letter spans exactly like Nyntax:
     each word is split into <span class="word-chunk">
     each character is a <span class="letter"> */
  function buildWord(text) {
    var frag = document.createDocumentFragment();
    text.split(' ').forEach(function (chunk, ci, chunks) {
      var c = document.createElement('span');
      c.className = 'nt-chunk';
      chunk.split('').forEach(function (ch) {
        var l = document.createElement('span');
        l.className = 'nt-letter';
        l.textContent = ch;
        c.appendChild(l);
      });
      if (ci < chunks.length - 1) {
        var sp = document.createElement('span');
        sp.className = 'nt-space';
        sp.textContent = ' ';
        c.appendChild(sp);
      }
      frag.appendChild(c);
    });
    return frag;
  }

  /* Animate letters IN — staggered blur(8px)→blur(0) + translateY(12px)→0 + opacity 0→1 */
  function animateIn(el) {
    var letters = el.querySelectorAll('.nt-letter');
    // First pass: set all to hidden immediately, no transition
    letters.forEach(function (l) {
      l.style.transition = 'none';
      l.style.opacity    = '0';
      l.style.filter     = 'blur(12px)';
      l.style.transform  = 'translateY(14px)';
    });
    // Second pass: after browser paints hidden state, animate each letter in with stagger
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        letters.forEach(function (l, i) {
          (function (letter, delay) {
            setTimeout(function () {
              letter.style.transition = 'opacity .42s ease, filter .42s ease, transform .42s ease';
              letter.style.opacity    = '1';
              letter.style.filter     = 'blur(0px)';
              letter.style.transform  = 'translateY(0)';
            }, delay);
          })(l, i * 35);
        });
      });
    });
  }

  /* Animate letters OUT — staggered blur(0)→blur(6px) + translateY(0)→-10px + opacity 1→0 */
  function animateOut(el, cb) {
    var letters = el.querySelectorAll('.nt-letter');
    var total   = letters.length;
    letters.forEach(function (l, i) {
      (function (letter, delay) {
        setTimeout(function () {
          letter.style.transition = 'opacity .28s ease, filter .28s ease, transform .28s ease';
          letter.style.opacity    = '0';
          letter.style.filter     = 'blur(6px)';
          letter.style.transform  = 'translateY(-10px)';
        }, delay);
      })(l, i * 22);
    });
    // Fire callback after all letters finish animating out
    setTimeout(cb, total * 22 + 300);
  }

  /* Initial render */
  container.setAttribute('aria-label', WORDS.join(', '));
  container.appendChild(buildWord(WORDS[current]));
  animateIn(container);

  /* Cycle every 2.8s */
  setInterval(function () {
    animateOut(container, function () {
      current = (current + 1) % WORDS.length;
      container.textContent = '';
      container.appendChild(buildWord(WORDS[current]));
      animateIn(container);
    });
  }, 2800);
});
</script>

{{-- ── DEVICE MOCKUP / VIDEO SECTION ── --}}
<style>
.device-section {
  position: relative; z-index: 1;
  padding: 0 40px 100px;
  background: var(--void);
  display: flex; align-items: center; justify-content: center;
}
.device-frame {
  width: 100%; max-width: 1100px;
  aspect-ratio: 16/9;
  border-radius: 24px;
  border: 3px solid rgba(var(--brand-rgb),.13);
  background: var(--panel);
  padding: 5px;
  box-shadow:
    0 2px 0 rgba(var(--brand-rgb),.06) inset,
    0 40px 100px rgba(var(--brand-rgb),.16),
    0 8px 32px rgba(var(--brand-rgb),.09);
  transform-origin: center top;
  will-change: transform;
}
.device-inner {
  width: 100%; height: 100%;
  border-radius: 18px;
  background: rgba(var(--brand-rgb),.03);
}
/* A promo image sets its own shape, so nothing is cropped and it runs to the frame */
.device-frame.is-image { aspect-ratio: auto }
.device-frame.is-image .device-inner,.device-frame.is-image .device-screen { height: auto }
.device-frame.is-image img { width: 100%; height: auto; display: block }
.device-screen {
  position: relative; width: 100%; height: 100%;
  border-radius: 12px; overflow: hidden;
  background: var(--deep);
}
.device-screen video  { width:100%; height:100%; object-fit:cover; display:block }
.device-screen iframe { width:100%; height:100%; border:none; display:block }

/* Fallback animated mockup */
.device-fallback {
  width: 100%; height: 100%;
  background: linear-gradient(135deg, var(--tint-1) 0%, var(--panel) 60%, var(--tint-2) 100%);
  display: flex; align-items: stretch; justify-content: center;
  gap: 20px; padding: clamp(18px, 4.5%, 52px); box-sizing: border-box;
}
.mock-card {
  background: var(--panel); border-radius: 16px; padding: 20px;
  box-shadow: 0 4px 24px rgba(var(--brand-rgb),.1);
  border: 1px solid rgba(var(--brand-rgb),.07);
  flex: 1; display: flex; flex-direction: column; gap: 10px;
  overflow: hidden; min-width: 0;
}
.mock-card:nth-child(2) { margin-top: -14px; margin-bottom: 14px }
.mock-card-tag {
  display: inline-block; padding: 3px 10px; border-radius: 100px;
  background: rgba(var(--accent-rgb),.1);
  font-family: var(--font-ui); font-size: 9px; font-weight: 700;
  letter-spacing: 2px; text-transform: uppercase; color: var(--accent); width: fit-content;
}
.mock-card-img {
  flex: 1; min-height: 60px; border-radius: 12px;
  background: linear-gradient(135deg, rgba(var(--accent-rgb),.12), rgba(133,120,238,.2));
  display: flex; align-items: center; justify-content: center; font-size: clamp(1.8rem, 5vw, 4.6rem);
}
.mock-bar { height: 8px; border-radius: 100px; background: var(--deep) }
.mock-bar.w60 { width:60%; background:linear-gradient(90deg,var(--accent),var(--magenta)) }
.mock-bar.w75 { width:75% }
.mock-bar.w40 { width:40% }
.mock-bar.w50 { width:50%; background:linear-gradient(90deg,var(--brand),var(--accent)) }
.mock-bar.w35 { width:35%; background:linear-gradient(90deg,var(--magenta),var(--accent)) }
</style>

<div class="device-section">
  <div class="device-frame {{ empty($settings['promo_video_file']) && empty($settings['promo_video']) && !empty($settings['promo_image']) ? 'is-image' : '' }}">
    <div class="device-inner">
      <div class="device-screen">
        @if(!empty($settings['promo_video_file']))
          <video autoplay loop muted playsinline style="width:100%;height:100%;object-fit:cover;display:block">
            <source src="{{ asset($settings['promo_video_file']) }}">
          </video>
        @elseif(!empty($settings['promo_video']))
          {{-- YouTube embed via iframe --}}
          @php
            // Extract YouTube video ID from any YouTube URL format
            $yt_url = $settings['promo_video'];
            preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $yt_url, $yt_match);
            $yt_id = $yt_match[1] ?? null;
          @endphp
          @if($yt_id)
            <iframe
              src="https://www.youtube.com/embed/{{ $yt_id }}?autoplay=1&mute=1&loop=1&playlist={{ $yt_id }}&controls=0&showinfo=0&rel=0&modestbranding=1&playsinline=1"
              frameborder="0"
              allow="autoplay; encrypted-media"
              allowfullscreen
              style="width:100%;height:100%;border:none;display:block">
            </iframe>
          @else
            {{-- Fallback: direct video file --}}
            <video autoplay loop muted playsinline
              poster="{{ !empty($settings['promo_poster']) ? asset('storage/'.$settings['promo_poster']) : '' }}"
              style="width:100%;height:100%;object-fit:cover;display:block">
              <source src="{{ asset('storage/'.$settings['promo_video']) }}" type="video/mp4">
            </video>
          @endif
        @elseif(!empty($settings['promo_image']))
          <img src="{{ asset($settings['promo_image']) }}" alt="{{ $settings['site_name'] ?? 'SK Artistic' }} work preview">
        @else
          {{-- Animated UI mockup fallback --}}
          <div class="device-fallback">
            <div class="mock-card" >
              <div class="mock-card-tag">UI Design</div>
              <div class="mock-card-img"><x-icon name="palette" size="44" stroke="1.4"/></div>
              <div class="mock-bar w60"></div>
              <div class="mock-bar w75"></div>
              <div class="mock-bar w40"></div>
            </div>
            <div class="mock-card" >
              <div class="mock-card-tag">Development</div>
              <div class="mock-card-img"><x-icon name="code" size="44" stroke="1.4"/></div>
              <div class="mock-bar w50"></div>
              <div class="mock-bar w40"></div>
              <div class="mock-bar w75"></div>
            </div>
            <div class="mock-card" >
              <div class="mock-card-tag">Strategy</div>
              <div class="mock-card-img"><x-icon name="rocket" size="44" stroke="1.4"/></div>
              <div class="mock-bar w35"></div>
              <div class="mock-bar w75"></div>
              <div class="mock-bar w60"></div>
            </div>
          </div>
        @endif
      </div>
    </div>
  </div>
</div>


{{-- MARQUEE --}}
<div class="marquee-section">
  <div class="marquee-track">
    @php
      $marqueeLoop = array_merge($marqueeList, $marqueeList); // duplicate for seamless scroll
    @endphp
    @foreach($marqueeLoop as $w)<span class="m-word">{{ $w }}</span><span class="m-dot">◆</span>@endforeach
  </div>
</div>

{{-- STATEMENT --}}
<section class="statement">
  <p data-scrub-text>{{ ($settings['statement_text'] ?? '') ?: 'Every service delivered with obsessive attention to craft — from pixel-perfect design to production-grade code that performs.' }}</p>
</section>

{{-- SERVICES --}}
@if($services->count())
<section class="section" id="services">
  <div class="container">
    <x-sec-head key="home.services"><a href="{{ route('services') }}" class="btn-ghost">View All Services <span class="arr">→</span></a></x-sec-head>
    <div class="svc-grid hs">
      @foreach($services as $i => $service)
      @include('frontend.partials.service-card', ['service' => $service, 'index' => $i])
      @endforeach
    </div>
  </div>
</section>
@endif

{{-- FEATURED WORK --}}
@if($featured_portfolios->count())
<section class="section" id="work">
  <div class="container">
    <x-sec-head key="home.work"><a href="{{ route('portfolio') }}" class="btn-ghost">All Projects <span class="arr">→</span></a></x-sec-head>
    <div class="project-grid hs">
      @foreach($featured_portfolios as $project)
      @include('frontend.partials.project-card', ['project' => $project])
      @endforeach
    </div>
  </div>
</section>
@endif

{{-- CLIENT LOGOS --}}
@if($client_logos->count())
<section class="section" id="clients">
  <div class="container">
    <x-sec-head key="home.clients" align="center"/>
    <div class="clients-marquee">
      <div class="clients-track">
        @foreach($client_logos as $logo)
        <a class="client-logo" @if($logo->website_url) href="{{ $logo->website_url }}" target="_blank" rel="noopener" @endif aria-label="{{ $logo->name }}"><img src="{{ asset('storage/'.$logo->logo) }}" alt="{{ $logo->name }}"></a>
        @endforeach
      </div>
    </div>
  </div>
</section>
@endif

@include('frontend.partials.trust')

@include('frontend.partials.stats')

{{-- PROCESS --}}
@include('frontend.partials.process', ['key' => 'home.process'])

{{-- TESTIMONIALS --}}
@if($testimonials->count())
<section class="section" id="testimonials">
  <div class="container">
    <x-sec-head key="home.testimonials" align="center"/>
    <div class="testi-wrap hs">
      @foreach($testimonials as $t)
      <figure class="testi-block">
        <div class="testi-stars" role="img" aria-label="{{ $t->rating }} out of 5 stars">@for($i = 0; $i < $t->rating; $i++)<svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.4-5.8-3-5.8 3 1.1-6.4L2.6 9.4l6.5-.9z"/></svg>@endfor</div>
        <blockquote class="testi-text">{{ $t->review }}</blockquote>
        <figcaption><span class="testi-av" aria-hidden="true">{{ mb_strtoupper(mb_substr($t->client_name, 0, 1)) }}</span><span><b class="testi-name">{{ $t->client_name }}</b>@if($t->client_position)<small class="testi-role">{{ $t->client_position }}</small>@endif</span></figcaption>
      </figure>
      @endforeach
    </div>
  </div>
</section>
@endif

{{-- PRICING --}}
@if($pricing_plans->count())
<section class="section section-alt" id="pricing">
  <div class="container">
    <x-sec-head key="home.pricing" align="center" sub="No surprises. Honest numbers for serious work."/>
    <div class="price-wrap hs">
      @foreach($pricing_plans as $plan)
      @include('frontend.partials.pricing-card', ['plan' => $plan])
      @endforeach
    </div>
    @if($pricing_plans->count() > 1)<p class="price-compare"><a href="{{ route('pricing') }}#compare">Compare all plans side by side <x-icon name="arrow-right" size="16" stroke="2.2"/></a></p>@endif
  </div>
</section>
@endif

@include('frontend.partials.quote')

@include('frontend.partials.faq', ['key' => 'home.faq'])

<x-cta key="home.cta" eyebrow="Ready when you are" :text="'Join '.($settings['stats_clients'] ?? '70+').' businesses who trusted SK Artistic.'" label="Start Your Project" audit/>

@include('frontend.partials.instagram')

@endsection
