@php
  $stats = [
    ['stats_projects', '65+', 'Projects', 'briefcase'],
    ['stats_clients', '70+', 'Clients', 'users'],
    ['stats_reviews', '60+', '5-Star Reviews', 'star'],
    ['stats_revenue', '46+', 'Revenue (M)', 'trending'],
  ];
@endphp
<section class="section stats-sec" id="stats">
  <div class="container">
    <div class="st-panel">
      <x-sec-head key="home.stats"/>
      <div class="st-grid">
        @foreach($stats as [$key, $default, $label, $icon])
        @php $value = $settings[$key] ?? $default; @endphp
        <div class="st-card reveal">
          <span class="st-ico"><x-icon :name="$icon" size="22"/></span>
          <div class="stat-box-n" data-count="{{ preg_replace('/\D/', '', $value) }}">{{ $value }}</div>
          <div class="st-label">{{ $label }}</div>
        </div>
        @endforeach
      </div>
    </div>
  </div>
</section>
