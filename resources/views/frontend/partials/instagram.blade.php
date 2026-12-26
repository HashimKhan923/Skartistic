@if($instagram['url'] || $instagram['posts'] || $instagram['embeds'])
<section class="section" id="instagram">
  <div class="container">
    <x-sec-head key="home.instagram">
      @if($instagram['url'])
      <a href="{{ $instagram['url'] }}" class="ig-follow" target="_blank" rel="noopener"><x-icon name="instagram" size="18"/> {{ $instagram['handle'] ? '@'.$instagram['handle'] : 'Follow us' }}</a>
      @endif
    </x-sec-head>
    @if($instagram['posts'])
    <div class="ig-grid hs">
      @foreach($instagram['posts'] as $post)
      <a class="ig-post" href="{{ $post['permalink'] }}" target="_blank" rel="noopener" aria-label="{{ \Illuminate\Support\Str::limit($post['caption'], 90) ?: 'View post on Instagram' }}">
        <img src="{{ $post['image'] }}" alt="" loading="lazy" referrerpolicy="no-referrer">
        <span aria-hidden="true"><x-icon name="instagram" size="30"/></span>
      </a>
      @endforeach
    </div>
    @elseif($instagram['profile'])
    <div class="ig-profile"><iframe src="{{ $instagram['profile'] }}" title="Latest Instagram posts" loading="lazy"></iframe></div>
    @elseif($instagram['embeds'])
    <div class="ig-grid is-embeds hs">
      @foreach($instagram['embeds'] as $embed)
      <div class="ig-embed"><iframe src="{{ $embed }}" title="Instagram post" loading="lazy" scrolling="no"></iframe></div>
      @endforeach
    </div>
    @else
    <a class="ig-card reveal" href="{{ $instagram['url'] }}" target="_blank" rel="noopener">
      <span class="ig-card-ico"><x-icon name="instagram" size="30"/></span>
      <span class="ig-card-txt"><b>{{ $instagram['handle'] ? '@'.$instagram['handle'] : 'Our Instagram' }}</b><small>New work, behind the scenes and studio updates, posted there first.</small></span>
      <span class="ig-card-go">See our posts <x-icon name="arrow-up-right" size="16" stroke="2.2"/></span>
    </a>
    @endif
  </div>
</section>
@endif
