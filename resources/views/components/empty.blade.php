@props(['icon' => 'sparkles', 'title', 'text', 'href' => null, 'label' => 'Get In Touch'])
<div class="empty-state reveal">
  <div class="ico"><x-icon :name="$icon" size="30" stroke="1.6"/></div>
  <h3>{{ $title }}</h3>
  <p>{{ $text }}</p>
  <a href="{{ $href ?? route('contact') }}" class="btn-primary"><span>{{ $label }}</span></a>
</div>
