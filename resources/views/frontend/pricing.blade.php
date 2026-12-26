@extends('frontend.layouts.app')
@section('title','Pricing — '.($settings['site_name']??'SK Artistic'))
@section('content')
<x-page-hero key="pricing.hero" crumb="Pricing" sub="No hidden fees. No awkward calls. Just clear, honest numbers."/>
<section class="section" id="plans">
  <div class="container">
    @if($pricing_plans->isEmpty())
    <x-empty icon="calculator" title="Let's talk numbers" text="Every project is different. Tell us yours and we'll send a clear quote." label="Get a Quote"/>
    @else
    <div class="price-wrap hs">
      @foreach($pricing_plans as $plan)
      @include('frontend.partials.pricing-card', ['plan' => $plan])
      @endforeach
    </div>
    @endif
  </div>
</section>

@include('frontend.partials.compare')

@include('frontend.partials.faq', ['key' => 'pricing.faq'])

<x-cta key="pricing.cta" text="Book a free 15-minute call and we'll figure it out together." label="Talk to Us" audit/>
@endsection
