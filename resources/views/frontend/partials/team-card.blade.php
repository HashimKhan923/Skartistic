<article class="tm-card reveal" data-cursor="Profile">
  <div class="tm-photo">
    @if($member->photo)<img src="{{ asset('storage/'.$member->photo) }}" alt="{{ $member->name }}" loading="lazy">@else<span aria-hidden="true">{{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}</span>@endif
  </div>
  <div class="tm-body">
    <h3><a href="{{ route('team.member', $member->slug) }}" class="tm-link">{{ $member->name }}</a></h3>
    <div class="tm-pos">{{ $member->position }}</div>
    @if(!empty($bio) && $member->bio)<p>{{ \Illuminate\Support\Str::limit($member->bio, 100) }}</p>@endif
    @if(count($member->socialLinks()))
      @include('frontend.partials.social-links', ['links' => $member->socialLinks(), 'variant' => 'on-light'])
    @endif
    <span class="tm-more">View profile <x-icon name="arrow-right" size="15" stroke="2.2"/></span>
  </div>
</article>
