<a href="{{ route('blog.post', $post->slug) }}" class="bl-card reveal {{ !empty($lead) ? 'is-lead' : '' }}" data-cursor="Read">
  @include('frontend.partials.photo-frame', ['src' => $post->featured_image ? asset('storage/'.$post->featured_image) : null, 'letter' => $post->title, 'eager' => !empty($lead)])
  <div class="bl-body">
    <div class="bl-meta">@if($post->category)<span class="bl-cat">{{ $post->category }}</span>@endif<span>{{ ($post->published_at ?? $post->created_at)->format('M j, Y') }}</span>@if($post->read_time)<span>{{ $post->read_time }}</span>@endif</div>
    <h2 class="bl-title">{{ $post->title }}</h2>
    <p>{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($post->excerpt ?: $post->content))), !empty($lead) ? 210 : 120) }}</p>
    <span class="bl-more">Read article <x-icon name="arrow-right" size="16" stroke="2.2"/></span>
  </div>
</a>
