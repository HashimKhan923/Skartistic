{{-- Same frame for every picture: the photo is shown whole, and its own blurred colours fill any space left over --}}
<span class="pf">
  @if($src)
  <img class="pf-bg" src="{{ $src }}" alt="" aria-hidden="true" loading="lazy">
  <img class="pf-img" src="{{ $src }}" alt="{{ $letter }}" loading="{{ !empty($eager) ? 'eager' : 'lazy' }}">
  @else
  <span class="pf-ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($letter, 0, 1)) }}</span>
  @endif
</span>
