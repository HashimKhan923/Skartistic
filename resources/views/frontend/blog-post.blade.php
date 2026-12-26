@extends('frontend.layouts.app')
@section('title',$post->title.' — '.($settings['site_name']??'SK Artistic'))
@section('meta_description', $post->excerpt ?: Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($post->content))), 160))
@php
  $category = is_object($post->category) ? $post->category->name : $post->category;
  $author   = is_object($post->author) ? $post->author->name : $post->author;
  $date     = $post->published_at ?? $post->created_at;
  $shareUrl = urlencode(request()->url());
  $share = [
    'whatsapp' => ['WhatsApp', 'https://api.whatsapp.com/send?text='.urlencode($post->title.' '.request()->url())],
    'linkedin' => ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url='.$shareUrl],
    'twitter'  => ['X', 'https://twitter.com/intent/tweet?text='.urlencode($post->title).'&url='.$shareUrl],
    'facebook' => ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u='.$shareUrl],
  ];
@endphp
@section('content')
<article class="art">
  <x-page-hero class="art-hero" :title="$post->title" :crumb="Str::limit($post->title, 42)" :crumbs="['Blog' => route('blog')]">
    <x-slot:before>@if($category)<a class="bl-cat" href="{{ route('blog', ['category' => $category]) }}">{{ $category }}</a>@endif</x-slot:before>
    <div class="art-meta">
      @if($author)<span class="art-by"><i aria-hidden="true">{{ mb_strtoupper(mb_substr($author, 0, 1)) }}</i>{{ $author }}</span>@endif
      <span><x-icon name="calendar" size="16"/> <time datetime="{{ $date->toDateString() }}">{{ $date->format('F j, Y') }}</time></span>
      @if($post->read_time)<span><x-icon name="clock" size="16"/> {{ $post->read_time }}</span>@endif
    </div>
  </x-page-hero>
  <div class="container art-wrap">
    @if($post->featured_image)
    <figure class="art-cover reveal"><img src="{{ asset('storage/'.$post->featured_image) }}" alt="{{ $post->title }}"></figure>
    @endif
    <div class="art-grid {{ count($article['toc']) > 1 ? '' : 'no-toc' }}">
      @if(count($article['toc']) > 1)
      <aside class="art-toc">
        <details open>
          <summary>In this article <x-icon name="chevron-down" size="16" stroke="2.2"/></summary>
          <ol>@foreach($article['toc'] as $h)<li><a href="#{{ $h['id'] }}" data-no-curtain>{{ $h['text'] }}</a></li>@endforeach</ol>
        </details>
      </aside>
      @endif
      <div class="art-main">
        @if($post->excerpt && !Str::startsWith(Str::squish(strip_tags($article['html'])), Str::squish(Str::limit($post->excerpt, 60, ''))))<p class="art-lead">{{ $post->excerpt }}</p>@endif
        <div class="blog-content">{!! $article['html'] !!}</div>
        @if($post->tags && $post->tags->count())
        <div class="art-tags">@foreach($post->tags as $tag)<a href="{{ route('blog',['tag'=>$tag->slug]) }}">{{ $tag->name }}</a>@endforeach</div>
        @endif
        <div class="art-share">
          <b>Share this article</b>
          @include('frontend.partials.social-links', ['links' => array_map(fn ($s) => $s[1], $share), 'variant' => 'on-light'])
          <button type="button" class="art-copy" data-copy="{{ request()->url() }}"><x-icon name="link" size="16"/> <span>Copy link</span></button>
        </div>
      </div>
      <aside class="art-side">
        <div class="pd-cta"><h4>Work with us?</h4><p>Let's build your next big project together.</p><a href="{{ route('contact') }}">Get In Touch <x-icon name="arrow-right" size="15" stroke="2.4"/></a></div>
      </aside>
    </div>
  </div>
</article>
@if(isset($related) && $related->count())
<section class="section section-alt">
  <div class="container">
    <x-sec-head key="blog.related"><a href="{{ route('blog') }}" class="btn-ghost">All Articles <span class="arr">→</span></a></x-sec-head>
    <div class="bl-grid hs">
      @foreach($related as $rel)
      @include('frontend.partials.blog-card', ['post' => $rel])
      @endforeach
    </div>
  </div>
</section>
@endif
@endsection
