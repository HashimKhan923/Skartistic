@if($trust_groups->isNotEmpty())
<section class="section" id="trust">
  <div class="container">
    <x-sec-head key="home.trust" align="center"/>
    <div class="tr-groups">
      @foreach($trust_groups as $group)
      <div class="tr-group reveal">
        <div class="tr-head"><span class="tr-ico"><x-icon :name="$group->icon" size="17"/></span><h3>{{ $group->title }}</h3><span class="tr-count" aria-label="{{ $group->items->count() }} listed">{{ $group->items->count() }}</span></div>
        <div class="tr-cards">
          @foreach($group->items as $item)
          <{{ $item->url ? 'a' : 'div' }} class="tr-card" @if($item->url) href="{{ $item->url }}" target="_blank" rel="noopener" @endif>
            <span class="tr-logo"><img src="{{ asset('storage/'.$item->logo) }}" alt="" loading="lazy"></span>
            <span class="tr-txt"><b>{{ $item->name }}</b>@if($item->subtitle)<small>{{ $item->subtitle }}</small>@endif</span>
            @if($item->url)<span class="tr-ok" title="Open the public listing"><x-icon name="check" size="13" stroke="2.6"/></span>@endif
          </{{ $item->url ? 'a' : 'div' }}>
          @endforeach
        </div>
      </div>
      @endforeach
    </div>
    <div class="tr-foot reveal"><a href="{{ route('about') }}" class="tr-pill">Meet our partners <x-icon name="arrow-right" size="15" stroke="2.2"/></a><a href="{{ route('contact') }}" class="tr-link">Become a partner</a></div>
  </div>
</section>
@endif
