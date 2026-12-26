@extends('frontend.layouts.app')
@section('title','Blog — '.($settings['site_name']??'SK Artistic'))
@section('content')
<x-page-hero key="blog.hero" crumb="Blog" sub="Design, development, and digital strategy, straight from the studio."/>
<section class="section">
  <div class="container">
    @if(isset($categories) && $categories->count())
    <div class="filter-bar reveal">
      <a href="{{ route('blog') }}" class="filter-pill {{ !request('category') ? 'on' : '' }}">All</a>
      @foreach($categories as $cat)<a href="{{ route('blog',['category'=>$cat]) }}" class="filter-pill {{ request('category')==$cat ? 'on' : '' }}">{{ $cat }}</a>@endforeach
    </div>
    @endif
    @if($posts->isEmpty())
    <x-empty icon="pen" title="Fresh insights soon" text="Our next articles are on the way. In the meantime, ask us anything."/>
    @else
    <div class="bl-grid">
      @foreach($posts as $post)
      @include('frontend.partials.blog-card', ['post' => $post, 'lead' => $loop->first && $posts->onFirstPage()])
      @endforeach
    </div>
    @endif
    @if($posts->hasPages())
    <div class="pagi">
      @if(!$posts->onFirstPage())<a href="{{ $posts->previousPageUrl() }}">← Prev</a>@else<span class="disabled">← Prev</span>@endif
      @if($posts->hasMorePages())<a href="{{ $posts->nextPageUrl() }}">Next →</a>@else<span class="disabled">Next →</span>@endif
    </div>
    @endif
  </div>
</section>
@endsection
