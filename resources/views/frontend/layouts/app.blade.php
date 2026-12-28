<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
@php
  // SEO Manager > Settings > built-in default.
  $siteName  = $settings['site_name'] ?? 'SK Artistic';
  $seoTitle  = ($settings['seo_title'] ?? '') ?: (($settings['meta_title'] ?? '') ?: $siteName . ' — Beyond Ordinary');
  $seoDesc   = ($settings['seo_description'] ?? '') ?: (($settings['meta_description'] ?? '') ?: (($settings['site_tagline'] ?? '') ?: 'Full-cycle digital agency building the future.'));
  $ogImage   = $settings['og_image'] ?? '';
  $ogImage   = $ogImage && !\Illuminate\Support\Str::startsWith($ogImage, ['http://', 'https://']) ? asset($ogImage) : $ogImage;
  $trackId   = fn ($key) => preg_match('/^[A-Za-z0-9_-]+$/', $settings[$key] ?? '') ? $settings[$key] : null;
  $gaId      = $trackId('google_analytics_id');
  $gtmId     = $trackId('google_tag_manager_id');
  $pixelId   = $trackId('facebook_pixel_id');
  // Motion bundle is optional: a deploy without `npm run build` keeps working, just without the motion layer.
  $manifest    = public_path('build/manifest.json');
  $motionReady = is_file(public_path('hot')) || (is_file($manifest) && str_contains(file_get_contents($manifest), 'resources/js/motion.js'));
@endphp
<title>@yield('title', $seoTitle)</title>
<meta name="description" content="@yield('meta_description', $seoDesc)">
@if(!empty($settings['seo_keywords']))<meta name="keywords" content="{{ $settings['seo_keywords'] }}">@endif
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:title" content="@yield('title', ($settings['og_title'] ?? '') ?: $seoTitle)">
<meta property="og:description" content="@yield('meta_description', ($settings['og_description'] ?? '') ?: $seoDesc)">
@if($ogImage)<meta property="og:image" content="{{ $ogImage }}"><meta name="twitter:card" content="summary_large_image">@endif
<meta name="theme-color" content="#6655e7" id="meta-theme">
<script>
(function(){
  var d=document.documentElement,rm=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
  d.classList.add('js');
  var t=null;try{t=localStorage.getItem('sk-theme')}catch(e){}
  if(t!=='dark'&&t!=='light')t=window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';
  d.setAttribute('data-theme',t);
  @if($motionReady)
  if(!rm) d.classList.add('m-on');
  @endif
})();
</script>
<noscript><style>.reveal,.reveal-l,.reveal-r,.ab-anim,.sv-reveal,.sv-reveal-l,.sv-reveal-r,.sv-reveal-s,.ab-founder-row{opacity:1!important;transform:none!important;filter:none!important}.faq-answer,.job-body{grid-template-rows:1fr!important}</style></noscript>
<link rel="preload" href="{{ asset('fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/inter.css') }}">
<x-favicon/>
<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/base.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/site.css') }}">
@stack('head')
</head>
<body>
<a href="#main" class="skip-link" data-no-curtain>Skip to content</a>

<!-- PAGE CURTAIN -->
<div id="curtain" aria-hidden="true">
  <div class="cu-cols"><i></i><i></i><i></i><i></i><i></i></div>
  <div class="cu-stage">
    <div class="cu-word" data-word="{{ strtoupper($settings['site_name'] ?? 'SK Artistic') }}"></div>
    <div class="cu-count">000</div>
    <div class="cu-label"></div>
  </div>
</div>

<!-- GRAIN TEXTURE -->
<div id="grain"></div>

<!-- CURSOR -->
<div id="cur-dot"></div>
<div id="cur-ring"><span id="cur-label"></span></div>
<div id="cur-trail"></div>
<!-- SCROLL PROGRESS -->
<div id="spb"></div>
<!-- DATA FLOW LINE -->
<div class="data-line"></div>
<!-- CANVAS BG -->
<canvas id="bg-canvas" aria-hidden="true"></canvas>

@php
  // Prefer a direct chat with the business number; the social link may be a group invite.
  $waDigits = preg_replace('/\D/', '', (string) ($settings['site_phone'] ?? ''));
  $waHref   = $waDigits ? 'https://wa.me/'.$waDigits : ($settings['social_whatsapp'] ?? '');
@endphp
<!-- FLOATING BUTTONS: one column, so they can never cover each other -->
<div class="floats">
  <button type="button" id="to-top" aria-label="Scroll to top">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
  </button>
  @if($trustpilot['url'])
  <a href="{{ $trustpilot['url'] }}" class="float-btn tp-float" target="_blank" rel="noopener" aria-label="See our Trustpilot profile" data-tip="Trustpilot" data-no-curtain>
    @include('frontend.partials.trustpilot-star', ['size' => 30])
  </a>
  @endif
  @if($waHref)
  <a href="{{ $waHref }}" class="float-btn wa-float" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp" data-tip="WhatsApp" data-no-curtain>
    <svg width="30" height="30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.14-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.07c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.62.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.5 9.5 0 0 1-4.84-1.33l-.35-.2-3.6.94.96-3.5-.23-.36a9.47 9.47 0 0 1-1.45-5.06c0-5.24 4.27-9.5 9.52-9.5 2.54 0 4.93.99 6.72 2.79a9.43 9.43 0 0 1 2.79 6.72c0 5.24-4.27 9.5-9.51 9.5zm8.1-17.6A11.38 11.38 0 0 0 12.05.55C5.73.55.59 5.69.58 12a11.4 11.4 0 0 0 1.53 5.72L.5 23.5l5.9-1.55a11.42 11.42 0 0 0 5.64 1.44h.01c6.31 0 11.46-5.14 11.46-11.46 0-3.06-1.19-5.94-3.36-8.11z"/></svg>
  </a>
  @endif
</div>

@include('frontend.partials.announcement')

<!-- ═══ NAV ═══ -->
<nav class="nav" id="navbar">
  <a href="{{ route('home') }}" class="nav-logo">
    
    @if(!empty($settings['site_logo']))
      <img src="{{ asset($settings['site_logo']) }}" alt="{{ $settings['site_name'] ?? 'SK Artistic' }}" class="nav-logo-img">
    @else
    <div class="nav-logo-glyph"><span>SK</span></div>
      {{ $settings['site_name'] ?? 'SK ARTISTIC' }}
    @endif
  </a>

  <button class="ham" id="ham" aria-label="Menu" aria-expanded="false" aria-controls="nl"><span></span><span></span><span></span></button>

  @php
    $navSubs = [
      'services'  => $services_nav->map(fn ($s) => [route('service.detail', $s->slug), $s->title])->all(),
      'portfolio' => [[route('portfolio'), 'Our Projects'], [route('gallery'), 'Gallery']],
      'blog'      => [[route('blog'), 'Latest Articles'], [route('blog', ['category' => 'case-studies']), 'Case Studies']],
    ];
    $navLinks = [
      ['home', 'Home', 'home'], ['about', 'About', 'about'], ['services', 'Services', 'service*'],
      ['portfolio', 'Portfolio', 'portfolio*|gallery'], ['pricing', 'Pricing', 'pricing'], ['team', 'Team', 'team*'],
      ['blog', 'Blog', 'blog*'], ['careers', 'Careers', 'careers*'],
    ];
  @endphp
  <ul class="nav-center" id="nl" data-lenis-prevent>
    @foreach($navLinks as [$name, $label, $match])
    @php $sub = $navSubs[$name] ?? []; $on = request()->routeIs(...explode('|', $match)); @endphp
    <li @if($sub) class="has-sub" @endif>
      <a href="{{ route($name) }}" @if($on) class="active" @endif @if(request()->routeIs($name)) aria-current="page" @endif>{{ $label }}@if($sub)<svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>@endif</a>
      @if($sub)
      <button type="button" class="nav-sub" aria-label="Show {{ $label }} links" aria-expanded="false"><x-icon name="chevron-down" size="18"/></button>
      <div class="nav-dropdown {{ count($sub) > 5 ? 'is-wide' : '' }}"><div class="nav-dropdown-in">
        @foreach($sub as [$href, $text])<a href="{{ $href }}"><span class="nav-dropdown-dot"></span>{{ $text }}</a>@endforeach
      </div></div>
      @endif
    </li>
    @endforeach
    <li class="nav-m-cta"><a href="{{ route('contact') }}">Start a project <x-icon name="arrow-right" size="16"/></a></li>
  </ul>

  <button type="button" class="theme-btn" id="theme-btn" aria-label="Switch colour theme">
    <svg class="i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
    <svg class="i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
  </button>

  <a href="{{ route('contact') }}" class="nav-cta">
    Contact
    <span class="nav-cta-arrow" aria-hidden="true"><x-icon name="arrow-up-right" size="12" stroke="2.4"/></span>
  </a>
</nav>

<!-- ═══ MAIN ═══ -->
<main class="page-wrap" id="main">
  @yield('content')
</main>

<!-- ═══ FOOTER ═══ -->
<footer>
  <div class="footer-inner">
    <div class="footer-top">
      <div>
        @if(!empty($settings['site_logo']))
        <a href="{{ route('home') }}" class="footer-logo"><img src="{{ asset($settings['site_logo']) }}" alt="{{ $settings['site_name'] ?? 'SK Artistic' }}" loading="lazy"></a>
        @else
        <span class="footer-brand">{{ $settings['site_name'] ?? 'SK Artistic' }}</span>
        @endif
        <p class="footer-tagline">{{ $settings['site_tagline'] ?? 'Designing without borders.' }}</p>
        @include('frontend.partials.social-links', ['links' => [
          'instagram' => $settings['social_instagram'] ?? null,
          'whatsapp'  => $settings['social_whatsapp'] ?? null,
          'pinterest' => $settings['social_pinterest'] ?? null,
          'youtube'   => $settings['social_youtube'] ?? null,
          'linkedin'  => $settings['social_linkedin'] ?? null,
          'twitter'   => $settings['social_twitter'] ?? null,
        ]])
      </div>
      <div class="footer-col">
        <h5>Services</h5>
        <ul>@foreach($services_nav as $s)<li><a href="{{ route('service.detail',$s->slug) }}">{{ $s->title }}</a></li>@endforeach</ul>
      </div>
      <div class="footer-col">
        <h5>Company</h5>
        <ul>
          <li><a href="{{ route('about') }}">About Us</a></li>
          <li><a href="{{ route('portfolio') }}">Portfolio</a></li>
          <li><a href="{{ route('gallery') }}">Gallery</a></li>
          <li><a href="{{ route('pricing') }}">Pricing</a></li>
          <li><a href="{{ route('blog') }}">Blog</a></li>
          <li><a href="{{ route('team') }}">Our Team</a></li>
          <li><a href="{{ route('careers') }}">Careers</a></li>
          @foreach($menu_pages ?? [] as $mp)
          <li><a href="{{ route('page', $mp->slug) }}">{{ $mp->title }}</a></li>
          @endforeach
        </ul>
      </div>
      <div class="footer-col">
        <h5>Contact</h5>
        <ul>
          <li><a href="{{ route('contact') }}">Get In Touch</a></li>
          <li><a href="{{ route('free-audit') }}">Free Audit</a></li>
          @if(!empty($settings['site_email']))<li><a href="mailto:{{ $settings['site_email'] }}">{{ $settings['site_email'] }}</a></li>@endif
          @if(!empty($settings['site_phone']))<li><a href="tel:{{ $settings['site_phone'] }}">{{ $settings['site_phone'] }}</a></li>@endif
        </ul>
        @if($trustpilot['url'])
        <div class="footer-verified">
          <h5>Verified By</h5>
          <a href="{{ $trustpilot['url'] }}" class="tp-logo" target="_blank" rel="noopener" aria-label="SK Artistic on Trustpilot">
            @if($trustpilot['logo'])<img src="{{ $trustpilot['logo'] }}" alt="Trustpilot" loading="lazy">@else @include('frontend.partials.trustpilot-star', ['size' => 28])<span>Trustpilot</span>@endif
          </a>
        </div>
        @endif
      </div>
    </div>
    <div class="footer-badges">
      @foreach($footer_partners as $partner)
      <a class="f-badge" @if($partner['url']) href="{{ $partner['url'] }}" target="_blank" rel="noopener" @endif>
        <span class="f-badge-logo">@if($partner['logo'])<img src="{{ $partner['logo'] }}" alt="{{ $partner['name'] }}" loading="lazy">@else<b>{{ strtoupper(substr($partner['name'], 0, 1)) }}</b>@endif</span>
        <span class="f-badge-txt"><small>{{ $partner['label'] }}</small><b>{{ $partner['name'] }}</b></span>
      </a>
      @endforeach
      <div class="f-badge">
        <span class="f-badge-logo">@if(!empty($settings['trademark_logo']))<img src="{{ asset($settings['trademark_logo']) }}" alt="Registered trademark" loading="lazy">@else<svg viewBox="0 0 24 24" width="36" height="36" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M9 17V7h3.6a3 3 0 0 1 0 6H9m3.8 0L16 17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>@endif</span>
        <span class="f-badge-txt"><small>Registered</small><b>Trademark</b></span>
      </div>
      <a class="f-badge" @if(!empty($settings['google_reviews_url'])) href="{{ $settings['google_reviews_url'] }}" target="_blank" rel="noopener" @endif>
        <span class="f-badge-logo">@if(!empty($settings['google_reviews_logo']))<img src="{{ asset($settings['google_reviews_logo']) }}" alt="Google Reviews" loading="lazy">@else<svg viewBox="0 0 24 24" width="36" height="36" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>@endif</span>
        <span class="f-badge-txt"><small>Google</small><b>Reviews</b></span>
      </a>
    </div>
    <div class="footer-bottom">
      <span>{{ html_entity_decode(strip_tags($settings['footer_copyright'] ?? '© 2026 SK Artistic. All rights reserved.')) }}</span>
      <div class="footer-legal">
        <a href="{{ route('page', 'terms-conditions') }}">Terms</a>
        <a href="{{ route('page', 'privacy-policy') }}">Privacy</a>
        <a href="{{ route('free-audit') }}">Free Audit</a>
      </div>
    </div>
  </div>
</footer>

<!-- ═══ GLOBAL SCRIPTS ═══ -->
<script>
(function(){
  var root=document.documentElement,
      all=function(s){return Array.prototype.slice.call(document.querySelectorAll(s))};

  /* ── NAV SCROLL + PROGRESS ── */
  var nav=document.getElementById('navbar'),spb=document.getElementById('spb'),top=document.getElementById('to-top');
  function onScroll(){
    var max=document.documentElement.scrollHeight-window.innerHeight,y=window.scrollY;
    spb.style.width=(max>0?y/max*100:0)+'%';
    nav.classList.toggle('scrolled',y>40);
    if(top)top.classList.toggle('show',y>700);
    if(bar)root.style.setProperty('--ann',Math.max(0,barH-y)+'px');
  }
  var bar=document.getElementById('ann'),barH=0;
  function measureBar(){barH=bar&&bar.isConnected?bar.offsetHeight:0;if(!barH)root.style.setProperty('--ann','0px');onScroll()}
  window.skMeasureBar=measureBar;
  if(bar){window.addEventListener('resize',measureBar,{passive:true});measureBar()}
  window.addEventListener('scroll',onScroll,{passive:true});onScroll();
  if(top)top.addEventListener('click',function(){window.skScrollTo?window.skScrollTo(0):window.scrollTo({top:0,behavior:'smooth'})});

  /* ── HAMBURGER ── */
  var ham=document.getElementById('ham'),nl=document.getElementById('nl');
  function setMenu(open){root.classList.toggle('nav-open',open);ham.classList.toggle('open',open);nl.classList.toggle('open',open);ham.setAttribute('aria-expanded',open?'true':'false')}
  ham.addEventListener('click',function(){setMenu(!nl.classList.contains('open'))});
  nl.querySelectorAll('a').forEach(function(a){a.addEventListener('click',function(){setMenu(false)})});
  all('.nav-sub').forEach(function(b){b.addEventListener('click',function(){
    var li=b.closest('li'),open=!li.classList.contains('sub-open');
    all('.has-sub.sub-open').forEach(function(o){o.classList.remove('sub-open');o.querySelector('.nav-sub').setAttribute('aria-expanded','false')});
    li.classList.toggle('sub-open',open);b.setAttribute('aria-expanded',open?'true':'false');
  })});
  document.addEventListener('click',function(e){if(nl.classList.contains('open')&&!nav.contains(e.target))setMenu(false)});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'){setMenu(false);window.closeLightbox()}});

  /* ── FAQ ── */
  all('.faq-q-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
      var item=btn.closest('.faq-item'),open=!item.classList.contains('active');
      Array.prototype.forEach.call(btn.closest('.faq-list').querySelectorAll('.faq-item.active'),function(o){o.classList.remove('active');o.querySelector('.faq-q-btn').setAttribute('aria-expanded','false')});
      item.classList.toggle('active',open);btn.setAttribute('aria-expanded',open?'true':'false');
    });
  });

  /* ── JOB ACCORDION ── */
  all('.job-head').forEach(function(h){
    h.setAttribute('role','button');h.setAttribute('tabindex','0');h.setAttribute('aria-expanded','false');
    function toggle(){
      var c=h.closest('.job-card'),open=!c.classList.contains('open');
      all('.job-card.open').forEach(function(o){o.classList.remove('open');o.querySelector('.job-head').setAttribute('aria-expanded','false')});
      c.classList.toggle('open',open);h.setAttribute('aria-expanded',open?'true':'false');
    }
    h.addEventListener('click',toggle);
    h.addEventListener('keydown',function(e){if((e.key==='Enter'||e.key===' ')&&e.target===h){e.preventDefault();toggle()}});
  });

  /* ── LIGHTBOX ── */
  window.openLightbox=function(src){var lb=document.getElementById('lightbox');if(lb){document.getElementById('lb-img').src=src;lb.style.display='flex'}};
  window.closeLightbox=function(){var lb=document.getElementById('lightbox');if(lb)lb.style.display='none'};

  /* ── THEME TOGGLE ── */
  var themeBtn=document.getElementById('theme-btn'),metaTheme=document.getElementById('meta-theme');
  function paintTheme(t){
    root.setAttribute('data-theme',t);
    if(metaTheme)metaTheme.content=t==='dark'?'#100d29':'#6655e7';
    themeBtn.setAttribute('aria-label',t==='dark'?'Switch to light mode':'Switch to dark mode');
    window.dispatchEvent(new Event('sk-theme'));
  }
  paintTheme(root.getAttribute('data-theme')||'light');
  themeBtn.addEventListener('click',function(e){
    var next=root.getAttribute('data-theme')==='dark'?'light':'dark';
    try{localStorage.setItem('sk-theme',next)}catch(err){}
    var still=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if(!document.startViewTransition||still){paintTheme(next);return}
    var r=themeBtn.getBoundingClientRect(),x=r.left+r.width/2,y=r.top+r.height/2,
        far=Math.hypot(Math.max(x,innerWidth-x),Math.max(y,innerHeight-y));
    document.startViewTransition(function(){paintTheme(next)}).ready.then(function(){
      root.animate({clipPath:['circle(0px at '+x+'px '+y+'px)','circle('+far+'px at '+x+'px '+y+'px)']},{duration:750,easing:'cubic-bezier(.16,1,.3,1)',pseudoElement:'::view-transition-new(root)'});
    }).catch(function(){});
  });
  // Follow the device setting until the visitor has made a choice
  if(window.matchMedia)matchMedia('(prefers-color-scheme: dark)').addEventListener('change',function(e){
    var saved=null;try{saved=localStorage.getItem('sk-theme')}catch(err){}
    if(!saved)paintTheme(e.matches?'dark':'light');
  });

  /* ── REVEAL (no motion bundle, or reduced motion) ── */
  function plainReveal(){
    var sel='.reveal,.reveal-l,.reveal-r',els=all(sel);
    if(!('IntersectionObserver' in window)){els.forEach(function(el){el.classList.add('vis')});return}
    var obs=new IntersectionObserver(function(entries){entries.forEach(function(e){if(e.isIntersecting){e.target.classList.add('vis');obs.unobserve(e.target)}})},{threshold:.07});
    els.forEach(function(el){obs.observe(el)});
  }
  if(!root.classList.contains('m-on'))plainReveal();
  else setTimeout(function(){ // bundle blocked or failed: fall back rather than leave content hidden
    if(!window.__skMotion){root.classList.remove('m-on');plainReveal()}
  },4500);
})();
</script>
<script src="{{ \App\Support\Asset::url('js/site.js') }}" defer></script>
@if($motionReady)
@vite(['resources/css/motion.css', 'resources/js/motion.js'])
@endif
@if($gtmId)
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f)})(window,document,'script','dataLayer',@json($gtmId));</script>
@endif
@if($gaId)
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',@json($gaId));</script>
@endif
@if($pixelId)
<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',@json($pixelId));fbq('track','PageView');</script>
@endif
</body>
</html>
