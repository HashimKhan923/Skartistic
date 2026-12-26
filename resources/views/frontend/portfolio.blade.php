@extends('frontend.layouts.app')
@section('title','Portfolio — '.($settings['site_name']??'SK Artistic'))
@section('content')
<x-page-hero key="portfolio.hero" crumb="Portfolio" :sub="($portfolios->total() ? $portfolios->total().' '.\Illuminate\Support\Str::plural('project', $portfolios->total()).' shipped. ' : '').'Here are the ones we\'re most proud of.'"/>
<section class="section">
  <div class="container">
    @if(isset($categories) && $categories->count())
    <div class="filter-bar reveal">
      <a href="{{ route('portfolio') }}" class="filter-pill {{ !request('category') ? 'on' : '' }}">All</a>
      @foreach($categories as $cat)
      <a href="{{ route('portfolio',['category'=>$cat]) }}" class="filter-pill {{ request('category')==$cat ? 'on' : '' }}">{{ ucfirst($cat) }}</a>
      @endforeach
    </div>
    @endif
    @if($portfolios->isEmpty())
    <x-empty icon="palette" title="New work loading" text="We're putting the finishing touches on our case studies. Want to be our next one?" label="Start a Project"/>
    @else
    <div class="project-grid">
      @foreach($portfolios as $project)
      @include('frontend.partials.project-card', ['project' => $project])
      @endforeach
    </div>
    @endif
    @if($portfolios->hasPages())
    <div class="pagi">
      @if(!$portfolios->onFirstPage())<a href="{{ $portfolios->previousPageUrl() }}">← Prev</a>@else<span class="disabled">← Prev</span>@endif
      @if($portfolios->hasMorePages())<a href="{{ $portfolios->nextPageUrl() }}">Next →</a>@else<span class="disabled">Next →</span>@endif
    </div>
    @endif
  </div>
</section>
<x-cta key="portfolio.cta" text="Let's make your project the next one on here." label="Start Your Project"/>
@endsection
