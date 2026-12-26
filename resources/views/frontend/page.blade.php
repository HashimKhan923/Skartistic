@extends('frontend.layouts.app')
@section('title', $page->meta_title ?? $page->title)
@section('meta_description', $page->meta_description ?: $page->title)
@section('content')
<x-page-hero :title="$page->title" :crumb="$page->title"/>
<section class="section">
  <div class="container" style="max-width:820px">
    <div class="blog-content">
      {!! \App\Support\Article::render($page->content, $page->title)['html'] !!}
    </div>
  </div>
</section>
@endsection
