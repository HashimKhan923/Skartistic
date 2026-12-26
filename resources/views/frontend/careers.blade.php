@extends('frontend.layouts.app')
@section('title','Careers — '.($settings['site_name']??'SK Artistic'))
@php $openCount = isset($jobs) ? $jobs->filter->isOpen()->count() : 0; @endphp
@section('content')
<x-page-hero key="careers.hero" crumb="Careers" sub="We're building something special. Come be part of it.">
  <a href="#openings" class="cr-hero-pill" data-no-curtain>@if($openCount)<span class="live-dot" aria-hidden="true"></span>{{ $openCount }} open {{ Str::plural('position', $openCount) }}@else No open positions right now @endif <x-icon name="chevron-down" size="16" stroke="2.2"/></a>
</x-page-hero>
<section class="section">
  <div class="container">
    <div class="cr-why">
      <x-sec-head key="careers.why" sub="We're a tight-knit crew of designers and developers who genuinely care about the work. You'll ship real work from day one, grow fast, and have direct impact on every project you touch."/>
      <div class="cr-perks">
        @foreach([['globe', 'Remote first', 'Work from anywhere. We care about output, not office hours.'], ['trending', 'Real growth', 'Ship real projects, build real skills, get real responsibility fast.'], ['wallet', 'Fair pay', "Competitive compensation. We pay what you're actually worth."], ['handshake', 'Great team', 'A crew that backs each other and celebrates wins together.']] as [$icon, $title, $text])
        <div class="cr-perk reveal"><span class="icb"><x-icon :name="$icon" size="22"/></span><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
        @endforeach
      </div>
    </div>
  </div>
</section>
<section class="section section-alt" id="openings">
  <div class="container">
    <x-sec-head key="careers.jobs"/>
    @if(isset($jobs) && $jobs->count())
    <div class="job-list">
      @foreach($jobs as $job)
      @php $apply = $job->applyUrl(); $away = $apply && !Str::startsWith($apply, [url('/'), 'mailto:']); @endphp
      <div class="job-card {{ $job->isOpen() ? '' : 'is-closed' }}" id="job-{{ $job->id }}">
        <div class="job-head">
          <div class="job-main">
            <span class="job-status {{ $job->isOpen() ? 'is-open' : '' }}">@if($job->isOpen() && $job->show_dot)<span class="live-dot" aria-hidden="true"></span>@elseif(!$job->isOpen())<x-icon name="lock" size="12" stroke="2.2"/>@endif{{ $job->isOpen() ? 'Open' : 'Closed' }}</span>
            <h3 class="job-title">{{ $job->title }}</h3>
            <ul class="job-tags">
              @if($job->department)<li><x-icon name="layers" size="15"/> {{ $job->department }}</li>@endif
              @if($job->location)<li><x-icon name="pin" size="15"/> {{ $job->location }}</li>@endif
              @if($job->type)<li><x-icon name="clock" size="15"/> {{ $job->type }}</li>@endif
              @if($job->experience)<li><x-icon name="briefcase" size="15"/> {{ $job->experience }}</li>@endif
            </ul>
            @if($job->summary)<p class="job-sum">{{ $job->summary }}</p>@endif
          </div>
          <span class="job-more"><span>Details</span><x-icon name="chevron-down" size="18" stroke="2.2"/></span>
        </div>
        <div class="job-body"><div><div class="job-body-inner">
          @if($job->description)<div class="job-desc">{!! nl2br(e($job->description)) !!}</div>@endif
          <div class="job-cols">
            @foreach([['Responsibilities', $job->responsibilities], ['Requirements', $job->requirements], ['Benefits', $job->benefits]] as [$label, $items])
            @if(!empty($items))<div><h4>{{ $label }}</h4><ul>@foreach($items as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif
            @endforeach
          </div>
          <div class="job-foot">
            @if($apply)
            <a href="{{ $apply }}" @if($away) target="_blank" rel="noopener" @endif class="btn-primary"><span>Apply for this role</span><x-icon name="arrow-right" size="15" stroke="2"/></a>
            @if($job->deadline)<span class="job-dead"><x-icon name="calendar" size="16"/> Apply before {{ $job->deadline->format('F j, Y') }}</span>@endif
            @else
            <span class="job-shut"><x-icon name="lock" size="16"/> This position is closed and no longer accepts applications.</span>
            @endif
          </div>
        </div></div></div>
      </div>
      @endforeach
    </div>
    @else
    <x-empty icon="briefcase" title="No openings right now" text="We're always interested in talented people. Drop us a line and introduce yourself." label="Say Hello"/>
    @endif
    <div class="join-band reveal">
      <div><h3>Don't see the right role?</h3><p>Send us your portfolio anyway. If you're exceptional, we'll find a way.</p></div>
      <a href="mailto:{{ $settings['site_email']??'hello@skartistic.com' }}?subject=Open%20Application" class="btn-outline">Send Portfolio <x-icon name="arrow-right" size="15" stroke="2"/></a>
    </div>
  </div>
</section>
@endsection
