@extends('frontend.layouts.app')
@section('title','About — '.($settings['site_name']??'SK Artistic'))

@section('content')
<style>

/* ---- Variables ---- */
.ab-page { --ab-fill:#e9eaf0; --ab-fill2:#f4f4f5; --ab-purple:var(--accent); --ab-muted:#6b7280; --ab-border:#e5e7eb; --ab-bg:#fff; --ab-bg2:#f9f9f9; --ab-text:#0f0f0f; }

/* ---- Reset for this page ---- */
.ab-page *, .ab-page *::before, .ab-page *::after { box-sizing:border-box; }
.ab-page { font-family:var(--font-b); color:var(--ab-text); background:var(--ab-bg); }

/* NOTE: No custom container defined here.
   All sections use the site's existing .container class
   so content aligns with the navbar automatically. */

/* ---- Animations ---- */
@keyframes ab-fadeup { from{opacity:0;transform:translateY(28px)} to{opacity:1;transform:translateY(0)} }
@keyframes ab-fadein { from{opacity:0} to{opacity:1} }
.ab-anim { opacity:0; }
.ab-anim.ab-visible { animation:ab-fadeup .65s ease forwards; }

/* ======================================================
   1. HERO
   ====================================================== */
.ab-hero { padding:110px 0 48px; }
.ab-hero .breadcrumb { margin-bottom:0 }
.ab-hero-tag {
  color:var(--ab-purple);
  font-size:14px;
  font-weight:600;
  letter-spacing:.03em;
  margin-bottom:14px;
  margin-top:30px;
  display:block;
  opacity:0;
  animation:ab-fadeup .5s ease forwards .05s;
}
.ab-hero h1 {
  font-size:clamp(2.2rem,5vw,3.6rem);
  font-weight:800;
  line-height:1.1;
  color:var(--ab-text);
  margin:0 0 18px;
  opacity:0;
  animation:ab-fadeup .55s ease forwards .15s;
}
.ab-hero-sub {
  font-size:clamp(1rem,1.8vw,1.15rem);
  font-weight:500;
  color:var(--ab-muted);
  max-width:640px;
  line-height:1.65;
  opacity:0;
  animation:ab-fadeup .55s ease forwards .25s;
}

/* ======================================================
   2. MISSION + PHOTOS (two-column)
   ====================================================== */
.ab-mission-wrap { padding:0 0 80px; }
.ab-mission-grid {
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:72px;
  align-items:start;
}
@media(max-width:768px){ .ab-mission-grid{ grid-template-columns:1fr; gap:40px; } }

/* left: text */
.ab-mission-title { font-size:20px; font-weight:800; margin:0 0 18px; color:var(--ab-text); }
.ab-mission-para { font-size:15px; line-height:1.85; color:var(--ab-muted); margin:0 0 18px; }

/* stats */
.ab-nums-label {
  font-size:11px; font-weight:700; letter-spacing:.12em; text-transform:uppercase;
  color:var(--ab-muted); margin:36px 0 0; padding-top:32px;
  border-top:1px solid var(--ab-border);
}
.ab-nums-grid {
  display:grid;
  grid-template-columns:1fr 1fr;
  border-top:1px solid var(--ab-border);
  margin-top:14px;
}
.ab-num-cell { padding:22px 0; border-bottom:1px solid var(--ab-border); }
.ab-num-cell:nth-child(odd)  { padding-right:24px; border-right:1px solid var(--ab-border); }
.ab-num-cell:nth-child(even) { padding-left:24px; }
.ab-num-big { font-size:2.8rem; font-weight:800; line-height:1; color:var(--ab-text); margin-bottom:5px; }
.ab-num-lbl { font-size:13px; color:var(--ab-muted); }

/* right: photo collage */
.ab-photos-col { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.ab-photo-item {
  border-radius:16px;
  overflow:hidden;
  background:var(--ab-fill);
  aspect-ratio:4/3;
  opacity:0;
  transform:translateY(24px);
}
.ab-photo-item.ab-visible { animation:ab-fadeup .6s ease forwards; }
.ab-photo-item:first-child { grid-column:1 / -1; aspect-ratio:16/9; }
.ab-photo-placeholder {
  width:100%; height:100%; min-height:160px;
  display:flex; align-items:center; justify-content:center;
  background:linear-gradient(135deg,var(--ab-fill2),var(--ab-fill));
  color:#bbb; font-size:2.5rem;
}

/* ======================================================
   3. MILESTONES / AWARDS
   ====================================================== */
.ab-milestones { padding:90px 0; text-align:center; }
.ab-sec-tag   { color:var(--ab-purple); font-size:13px; font-weight:600; letter-spacing:.04em; display:block; margin-bottom:10px; }
.ab-sec-h     { font-size:clamp(1.9rem,4vw,3rem); font-weight:800; color:var(--ab-text); margin:0 0 14px; line-height:1.1; }
.ab-sec-sub   { font-size:15px; color:var(--ab-muted); max-width:540px; margin:0 auto 52px; line-height:1.7; }

.ab-awards-card {
  background:var(--ab-fill2);
  border-radius:20px;
  padding:44px 36px;
  display:flex;
  justify-content:space-around;
  align-items:center;
  flex-wrap:wrap;
  gap:28px;
}
.ab-award-item {
  display:flex; flex-direction:column; align-items:center; gap:10px;
  flex:1; min-width:210px;
  opacity:0; transform:translateY(18px);
}
.ab-award-item.ab-visible { animation:ab-fadeup .55s ease forwards; }
.ab-award-logo { width:190px; max-width:100%; height:120px; object-fit:contain; background:none; border:0 }
.ab-award-brand  { width:190px; max-width:100%; height:120px; display:flex; align-items:center; justify-content:center; text-align:center; font-size:20px; font-weight:800; color:var(--ab-text); background:none; border:0; letter-spacing:-.01em; }
.ab-award-achiev { font-size:15px; font-weight:700; margin-top:6px; color:var(--ab-text); text-align:center; line-height:1.4; }
.ab-award-year   { font-size:13.5px; color:var(--ab-muted); }

/* ======================================================
   5. FOUNDERS
   ====================================================== */
.ab-founders { padding:80px 0; }
.ab-founder-row {
  display:grid;
  grid-template-columns:280px 1fr;
  gap:60px;
  align-items:center;
  padding:56px 0;
  border-bottom:1px solid var(--ab-border);
  opacity:0; transform:translateY(28px);
  transition:opacity .6s ease, transform .6s ease;
}
.ab-founder-row.ab-reverse { grid-template-columns:1fr 280px; }
.ab-founder-row.ab-reverse .ab-founder-photo { order:2; }
.ab-founder-row.ab-reverse .ab-founder-text  { order:1; }
.ab-founder-row.ab-visible { opacity:1; transform:translateY(0); }
@media(max-width:760px){
  .ab-founder-row, .ab-founder-row.ab-reverse { grid-template-columns:1fr; }
  .ab-founder-row.ab-reverse .ab-founder-photo,
  .ab-founder-row.ab-reverse .ab-founder-text { order:unset; }
}
.ab-founder-photo { border-radius:20px; overflow:hidden; background:var(--ab-fill); box-shadow:0 4px 28px rgba(0,0,0,.09); }
.ab-founder-photo img  { width:100%; height:auto; display:block; }
.ab-founder-photo-ph   { width:100%; height:300px; display:flex; align-items:center; justify-content:center; font-size:72px; color:#ccc; }
.ab-founder-name { font-size:clamp(1.5rem,3vw,2rem); font-weight:800; margin:0 0 14px; }
.ab-founder-bio  { font-size:14px; color:var(--ab-muted); line-height:1.85; margin:0 0 24px; }
.ab-founder-meta { display:flex; gap:36px; flex-wrap:wrap; }
.ab-founder-meta-grp { display:flex; flex-direction:column; gap:3px; }
.ab-founder-meta-lbl { font-size:12px; color:var(--ab-muted); }
.ab-founder-meta-val { font-size:14px; font-weight:700; }
.ab-founder-links { display:flex; gap:8px; margin-top:16px; }
.ab-founder-link {
  width:34px; height:34px; border:1px solid var(--ab-border); border-radius:7px;
  display:flex; align-items:center; justify-content:center;
  color:var(--ab-muted); text-decoration:none; transition:all .2s;
}
.ab-founder-link:hover { border-color:var(--ab-purple); color:var(--ab-purple); }
.ab-founder-link svg { width:15px; height:15px; }

</style>

<div class="ab-page">

{{-- ============================================================
     1. HERO
     ============================================================ --}}
<section class="ab-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="{{ route('home') }}">Home</a><span class="sep">/</span><span aria-current="page">About</span></nav>
    <span class="ab-hero-tag">{{ $about->hero_tag ?? 'About us' }}</span>
    <h1>{{ $about->hero_title ?? "Building Tomorrow's Digital Frontier" }}</h1>
    <p class="ab-hero-sub">{{ $about->hero_subtitle ?? 'We are a team of developers who are passionate about building beautiful and functional websites and mobile apps.' }}</p>
  </div>
</section>

{{-- ============================================================
     2. MISSION + PHOTOS
     ============================================================ --}}
<section class="ab-mission-wrap">
  <div class="container">
    <div class="ab-mission-grid">

      {{-- LEFT: text + stats --}}
      <div>
        <h2 class="ab-mission-title ab-anim">{{ $about->mission_title ?? 'Our mission' }}</h2>
        <p class="ab-mission-para ab-anim">{{ $about->mission_text_1 ?? "At SK Artistic, we're committed to revolutionizing the way businesses harness technology. Our mission is to arm our clients with a decisive advantage over their competition through innovative, custom-built software solutions that break the mold. We stop at nothing to deliver the tools and insights you need to lead your market." }}</p>
        <p class="ab-mission-para ab-anim">{{ $about->mission_text_2 ?? "We're fanatical about our craft — investing the time to decode every nuance of your business so we understand your challenges better than you do. We stand shoulder-to-shoulder with you, because in today's digital arena, every breakthrough is a shared secret. In our journey, we've built an unbreakable bond with our clients; when one of us triumphs, we all rise." }}</p>

        <div class="ab-nums-label ab-anim">{{ $about->stats_label ?? 'THE NUMBERS' }}</div>
        <div class="ab-nums-grid">
          <div class="ab-num-cell ab-anim">
            <div class="ab-num-big" data-count="{{ preg_replace('/\D/','',$about->stat_clients_num??'70') }}">{{ $about->stat_clients_num ?? '70+' }}</div>
            <div class="ab-num-lbl">{{ $about->stat_clients_label ?? 'Satisfied Clients' }}</div>
          </div>
          <div class="ab-num-cell ab-anim" style="transition-delay:.08s">
            <div class="ab-num-big" data-count="{{ preg_replace('/\D/','',$about->stat_projects_num??'65') }}">{{ $about->stat_projects_num ?? '65+' }}</div>
            <div class="ab-num-lbl">{{ $about->stat_projects_label ?? 'Projects' }}</div>
          </div>
          <div class="ab-num-cell ab-anim" style="transition-delay:.14s">
            <div class="ab-num-big">{{ $about->stat_satisfaction_num ?? '99.5%' }}</div>
            <div class="ab-num-lbl">{{ $about->stat_satisfaction_label ?? 'Satisfaction Rate' }}</div>
          </div>
          <div class="ab-num-cell ab-anim" style="transition-delay:.2s">
            <div class="ab-num-big" data-count="{{ preg_replace('/\D/','',$about->stat_experience_num??'5') }}">{{ $about->stat_experience_num ?? '5+' }}</div>
            <div class="ab-num-lbl">{{ $about->stat_experience_label ?? 'Years of Experience' }}</div>
          </div>
        </div>
      </div>

      {{-- RIGHT: photos collage --}}
      <div class="ab-photos-col">
        {{-- Photo 1 (wide, spans full width of right column) --}}
        <div class="ab-photo-item ab-anim">
          @if(!empty($about->photo_1))
            @include('frontend.partials.photo-frame', ['src' => asset($about->photo_1), 'letter' => 'The SK Artistic team'])
          @else
            <div class="ab-photo-placeholder"><x-icon name="users" size="40" stroke="1.3"/></div>
          @endif
        </div>
        {{-- Photo 2 --}}
        <div class="ab-photo-item ab-anim" style="animation-delay:.12s">
          @if(!empty($about->photo_2))
            @include('frontend.partials.photo-frame', ['src' => asset($about->photo_2), 'letter' => 'The SK Artistic team'])
          @else
            <div class="ab-photo-placeholder"><x-icon name="handshake" size="40" stroke="1.3"/></div>
          @endif
        </div>
        {{-- Photo 3 --}}
        <div class="ab-photo-item ab-anim" style="animation-delay:.24s">
          @if(!empty($about->photo_3))
            @include('frontend.partials.photo-frame', ['src' => asset($about->photo_3), 'letter' => 'The SK Artistic team'])
          @else
            <div class="ab-photo-placeholder"><x-icon name="rocket" size="40" stroke="1.3"/></div>
          @endif
        </div>
      </div>

    </div>
  </div>
</section>

{{-- ============================================================
     3. MILESTONES / AWARDS
     ============================================================ --}}
<section class="ab-milestones" style="background:var(--ab-bg)">
  <div class="container">
    <x-sec-head key="about.awards" align="center" :tag="$about->milestones_tag ?? 'Milestones That Matter'" :fallback="$about->milestones_title ?? 'Our Journey of Impact'" :sub="$about->milestones_subtitle ?? 'From startups to enterprises, we\'ve empowered businesses through innovative software solutions and transformative results.'"/>

    <div class="ab-awards-card">
      @forelse($awards ?? [] as $award)
        <div class="ab-award-item ab-anim">
          @if(!empty($award->logo_path))
            <img src="{{ asset($award->logo_path) }}" alt="{{ $award->platform }}" class="ab-award-logo" loading="lazy">
          @else
            <div class="ab-award-brand">{{ $award->platform }}</div>
          @endif
          <div class="ab-award-achiev">{{ $award->achievement }}</div>
          <div class="ab-award-year">{{ $award->year }}</div>
        </div>
      @empty
        @foreach([
          ['Clutch','Making Waves on the World Stage','2024'],
          ['techreviewer','Top Rising Company','2025'],
          ['DESIGNRUSH','Where Vision Meets Code','2024'],
          ['TopDevelopers','Ranked Among the Top','2025'],
          ['GoodFirms','Enduring Excellence','2024'],
        ] as $i => $a)
        <div class="ab-award-item ab-anim" style="animation-delay:{{ $i * .1 }}s">
          <div class="ab-award-brand">{{ $a[0] }}</div>
          <div class="ab-award-achiev">{{ $a[1] }}</div>
          <div class="ab-award-year">{{ $a[2] }}</div>
        </div>
        @endforeach
      @endforelse
    </div>
  </div>
</section>

{{-- ============================================================
     4. CORE VALUES
     ============================================================ --}}
@php
  $valueCards = isset($values) && $values->count()
    ? $values->map(fn ($v) => [\App\Support\Icons::name($v->icon, 'target'), $v->title, $v->description])->all()
    : [
      ['award', 'Be world-class', 'We hold ourselves to the highest standards in every project, delivering exceptional design, architecture, and performance to help our clients lead in their industries.'],
      ['shield', 'Take responsibility', 'We own our work, honor our commitments, and proactively solve problems, ensuring reliability, trust, and excellence at every stage of development.'],
      ['users', 'Be supportive', 'We thrive as a team. By uplifting each other and our clients, we create an environment where collaboration leads to innovation.'],
      ['book', 'Always learning', 'Technology evolves fast, and so do we. Continuous learning and curiosity fuel our growth and keep us ahead of the curve.'],
      ['lightbulb', 'Share everything you know', 'We believe in open knowledge. By sharing insights, we empower our team, uplift our partners, and strengthen the software community.'],
      ['clock', 'Enjoy downtime', 'Great ideas need fresh minds. We respect balance and believe rest is essential for creativity, clarity, and sustainable excellence.'],
    ];
@endphp
<section class="section section-alt" id="values">
  <div class="container">
    <x-sec-head key="about.values" align="center" :tag="$about->values_tag ?? 'What Drives Us'" :fallback="$about->values_title ?? 'Our Core Values'" :sub="$about->values_subtitle ?? 'The principles that guide every line of code we write.'"/>
    <div class="vl-grid">
      @foreach($valueCards as [$icon, $title, $text])
      <div class="vl-card reveal"><span class="icb"><x-icon :name="$icon" size="24" stroke="1.7"/></span><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
      @endforeach
    </div>
  </div>
</section>


{{-- ============================================================
     5. FOUNDERS (alternating left / right)
     ============================================================ --}}
@if(isset($founders) && $founders->count())
<section class="ab-founders">
  <div class="container">
    @foreach($founders as $i => $founder)
    <div class="ab-founder-row ab-anim {{ $i % 2 !== 0 ? 'ab-reverse' : '' }}">
      <div class="ab-founder-photo">
        @if($founder->photo)
          <img src="{{ asset($founder->photo) }}" alt="{{ $founder->name }}">
        @else
          <div class="ab-founder-photo-ph"><x-icon name="user" size="72" stroke="1.1"/></div>
        @endif
      </div>
      <div class="ab-founder-text">
        <h3 class="ab-founder-name">Hi, I'm {{ $founder->name }}!</h3>
        <p class="ab-founder-bio">{{ $founder->bio }}</p>
        <div class="ab-founder-meta">
          @if(!empty($founder->company))
          <div class="ab-founder-meta-grp">
            <span class="ab-founder-meta-lbl">Co-founder of:</span>
            <span class="ab-founder-meta-val">{{ $founder->company }}</span>
          </div>
          @endif
          <div class="ab-founder-meta-grp">
            <span class="ab-founder-meta-lbl">Find me on:</span>
            <div class="ab-founder-links">
              @if(!empty($founder->website))
              <a href="{{ $founder->website }}" class="ab-founder-link" target="_blank" rel="noopener" title="Website">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 0 20M12 2a15.3 15.3 0 0 0 0 20"/></svg>
              </a>
              @endif
              @if(!empty($founder->linkedin))
              <a href="{{ $founder->linkedin }}" class="ab-founder-link" target="_blank" rel="noopener" title="LinkedIn">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6zM2 9h4v12H2z"/><circle cx="4" cy="4" r="2"/></svg>
              </a>
              @endif
            </div>
          </div>
        </div>
      </div>
    </div>
    @endforeach
  </div>
</section>
@endif

{{-- ============================================================
     6. TEAM (only if data exists)
     ============================================================ --}}
@if(isset($team) && $team->count())
<section class="section" id="team">
  <div class="container">
    <x-sec-head key="about.team"><a href="{{ route('team') }}" class="btn-ghost">Full Team <span class="arr">→</span></a></x-sec-head>
    <div class="tm-grid is-four hs" style="--ratio:{{ $photo_ratio }}">
      @foreach($team->take(4) as $member)
      @include('frontend.partials.team-card', ['member' => $member])
      @endforeach
    </div>
  </div>
</section>
@endif

@include('frontend.partials.faq', [
  'key'      => 'about.faq',
  'tag'      => $about->faq_tag ?? 'FAQ',
  'fallback' => $about->faq_title ?? 'Frequently Asked Questions About SK Artistic',
  'sub'      => $about->faq_subtitle ?? 'Learn more about our agency, our services, and how we can help bring your digital vision to life.',
])

<x-cta key="about.cta" text="Let's build something extraordinary together."/>

</div>{{-- .ab-page --}}

<script>
(function(){
  /* ---- Scroll-reveal via IntersectionObserver ---- */
  var io = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting){
        e.target.classList.add('ab-visible');
        io.unobserve(e.target);
      }
    });
  }, { threshold: 0.12 });

  document.querySelectorAll('.ab-anim').forEach(function(el){ io.observe(el); });

  /* ---- Counter animation (the motion layer has its own odometer) ---- */
  var counterDone = document.documentElement.classList.contains('m-on');
  var numObs = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting && !counterDone){
        counterDone = true;
        e.target.querySelectorAll('[data-count]').forEach(function(el){
          var target = parseInt(el.dataset.count);
          var suffix = el.textContent.replace(/[\d]/g,'').trim();
          var current = 0;
          var step = Math.max(1, Math.ceil(target / 55));
          var t = setInterval(function(){
            current = Math.min(current + step, target);
            el.textContent = current + suffix;
            if(current >= target) clearInterval(t);
          }, 22);
        });
        numObs.unobserve(e.target);
      }
    });
  }, { threshold: 0.3 });

  var numGrid = document.querySelector('.ab-nums-grid');
  if(numGrid) numObs.observe(numGrid);
})();
</script>
@endsection
