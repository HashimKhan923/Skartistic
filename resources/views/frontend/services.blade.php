@extends('frontend.layouts.app')
@section('title','Services — '.($settings['site_name']??'SK Artistic'))
@section('content')

<x-page-hero key="services.hero" crumb="Services" sub="End-to-end digital services, from strategy and design to development and growth."/>

<section class="section">
  <div class="container">
    <x-sec-head key="services.list" sub="Every service is delivered with obsessive attention to craft, from pixel-perfect design to production-grade code that actually performs."/>
    @if($services->isEmpty())
    <x-empty icon="layers" title="Services coming soon" text="We're polishing our service list. Tell us what you need in the meantime." label="Talk to Us"/>
    @endif
    <div class="svc-grid hs">
      @foreach($services as $i => $service)
      @include('frontend.partials.service-card', ['service' => $service, 'index' => $i])
      @endforeach
    </div>
  </div>
</section>

@include('frontend.partials.process', ['key' => 'services.process'])

<x-cta key="services.cta" text="Tell us about your project. We'll respond within 24 hours." audit/>

@endsection
