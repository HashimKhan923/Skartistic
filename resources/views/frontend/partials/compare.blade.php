@if($compare_rows)
@php
  $isDifferent = fn ($row) => count(array_unique(array_map(fn ($p) => strtolower((string) ($row['values'][$p->id] ?? 'no')), $pricing_plans->all()))) > 1;
  $hasSame = collect($compare_rows)->contains(fn ($row) => ! $isDifferent($row));
@endphp
<section class="section section-alt" id="compare">
  <div class="container">
    <x-sec-head key="pricing.compare" align="center" sub="Every plan side by side, so you only pay for what you need."/>
    <div class="cmp reveal">
      <div class="cmp-bar">
        <span class="cmp-hint"><x-icon name="columns" size="16"/> Swipe sideways to see every plan</span>
        @if($hasSame)<label class="cmp-toggle"><input type="checkbox" data-cmp-diff><i aria-hidden="true"></i>Only show differences</label>@endif
      </div>
      <div class="cmp-scroll" tabindex="0" role="region" aria-label="Plan comparison table">
        <table class="cmp-table" style="--plans:{{ $pricing_plans->count() }}">
          <thead><tr>
            <th scope="col">What's included</th>
            @foreach($pricing_plans as $plan)
            <th scope="col" class="{{ $plan->is_featured ? 'is-best' : '' }}">
              @if($plan->is_featured)<span class="cmp-flag">Most popular</span>@endif
              <b>{{ $plan->name }}</b>
              <small>{{ $plan->price ? '$'.number_format($plan->price, 0).' '.$plan->price_suffix : 'Custom quote' }}</small>
            </th>
            @endforeach
          </tr></thead>
          <tbody>
            @foreach($compare_rows as $row)
            <tr class="{{ $isDifferent($row) ? '' : 'is-same' }} {{ !empty($row['highlight']) ? 'is-key' : '' }}">
              <th scope="row">{{ $row['label'] }}@if(!empty($row['highlight']))<span class="cmp-key" title="Key feature"><x-icon name="star" size="13"/></span>@endif</th>
              @foreach($pricing_plans as $plan)
              @php $value = (string) ($row['values'][$plan->id] ?? 'no'); @endphp
              <td class="{{ $plan->is_featured ? 'is-best' : '' }}">
                @if($value === 'yes')<span class="cmp-yes"><x-icon name="check" size="13" stroke="3"/><span class="sr">Included</span></span>
                @elseif($value === 'no' || $value === '')<span class="cmp-no"><span class="sr">Not included</span></span>
                @else{{ $value }}@endif
              </td>
              @endforeach
            </tr>
            @endforeach
          </tbody>
          <tfoot><tr><td></td>@foreach($pricing_plans as $plan)<td class="{{ $plan->is_featured ? 'is-best' : '' }}"><a href="{{ route('contact', ['plan' => $plan->name]) }}" class="cmp-cta {{ $plan->is_featured ? 'on' : '' }}">Choose plan</a></td>@endforeach</tr></tfoot>
        </table>
      </div>
    </div>
  </div>
</section>
@endif
