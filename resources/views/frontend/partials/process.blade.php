@php
  $process = [
    ['Discovery', 'compass', 'We deep-dive into your goals, audience, and competitive landscape before a single pixel is placed.'],
    ['Design & Build', 'layers', "High-fidelity prototypes, rapid iteration, production-grade code. You're involved at every checkpoint."],
    ['Launch & Grow', 'rocket', 'Rigorous testing, on-time delivery, and we stay post-launch, measuring and refining for real growth.'],
  ];
@endphp
<section class="section section-alt" id="process">
  <div class="container">
    <x-sec-head :key="$key" align="center"/>
    <div class="proc-row">
      @foreach($process as $i => [$step, $icon, $text])
      <div class="proc-item"><div class="proc-n" aria-hidden="true">0{{ $i + 1 }}</div><div class="proc-circle"><x-icon :name="$icon" size="24" stroke="1.7"/></div><div><h3>{{ $step }}</h3><p>{{ $text }}</p></div></div>
      @endforeach
    </div>
  </div>
</section>
