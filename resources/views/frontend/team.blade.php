@extends('frontend.layouts.app')
@section('title','Our Team — '.($settings['site_name']??'SK Artistic'))
@section('content')
<x-page-hero key="team.hero" crumb="Team" sub="Talented humans behind every pixel, line of code, and big idea that ships."/>
<section class="section">
  <div class="container">
    <x-sec-head key="team.list"/>
    @if($team->isEmpty())
    <x-empty icon="users" title="Team profiles coming soon" text="Our people are camera-shy for the moment. Come say hello, or join us." :href="route('careers')" label="View Openings"/>
    @else
    <div class="tm-grid" style="--ratio:{{ $photo_ratio }}">
      @foreach($team as $member)
      @include('frontend.partials.team-card', ['member' => $member, 'bio' => true])
      @endforeach
    </div>
    @endif
    <div class="join-band reveal">
      <div><div class="s-tag">{{ \App\Support\Headings::tag('team.join') }}</div><h2 class="s-h">{{ \App\Support\Headings::html('team.join') }}</h2><p>We're always looking for passionate creatives and engineers.</p></div>
      <a href="{{ route('careers') }}" class="btn-primary"><span>View Openings</span><x-icon name="arrow-right" size="15" stroke="2"/></a>
    </div>
  </div>
</section>
@endsection
