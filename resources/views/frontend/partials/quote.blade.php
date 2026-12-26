{{-- "Your exact price in 2 minutes": choices and prices come from Admin > Pricing > Quote builder --}}
@if($quote['enabled'] && count($quote['types']))
@php $ask = 'Priced in your quote'; @endphp
<section class="section" id="quote">
  <div class="container">
    <div class="qt reveal">
      <div class="qt-txt">
        <div class="qt-tag">{{ \App\Support\Headings::tag('home.quote') }}</div>
        <h2 class="s-h">{{ \App\Support\Headings::html('home.quote') }}</h2>
        <p>{{ $quote['intro'] }}</p>
        <div class="qt-btns"><button type="button" class="qt-go" data-quote-open>Get my quote <x-icon name="arrow-right" size="16" stroke="2.2"/></button><a href="{{ route('contact') }}" class="qt-start">Start a project</a></div>
      </div>
      <ol class="qt-steps">
        @foreach([['Pick your website', 'Business site, store, landing page or app'], ['Choose pages and features', 'Only what your business needs'], ['See every line', 'An itemised quote, with nothing hidden']] as $i => [$step, $note])
        <li><button type="button" data-quote-open="{{ $i }}"><span>{{ $i + 1 }}</span><span><b>{{ $step }}</b><small>{{ $note }}</small></span></button></li>
        @endforeach
      </ol>
      <div class="qt-card" aria-hidden="true">
        <div class="qt-card-top"><b>Your quote</b><span data-q="type">{{ $quote['types'][0]['name'] }}</span></div>
        <dl data-q="lines"></dl>
        <div class="qt-total"><span>Total</span><b data-q="total">{{ $ask }}</b></div>
        <div class="qt-dots"><i class="on"></i><i></i><i></i><span>Updates as you choose</span></div>
      </div>
    </div>
  </div>
</section>

<dialog class="qd" id="quote-dialog" aria-labelledby="qd-title" data-lenis-prevent>
  <form method="dialog" class="qd-in">
    <header><div><small>Step <b data-q="step">1</b> of 3</small><h3 id="qd-title">Pick your website</h3></div><button type="button" class="qd-x" data-quote-close aria-label="Close"><x-icon name="x" size="20"/></button></header>
    <div class="qd-prog"><i></i></div>
    <div class="qd-body">
      <fieldset data-step="Pick your website">
        <legend>What are you building?</legend>
        <div class="qd-opts">@foreach($quote['types'] as $i => $type)<label class="qd-opt"><input type="radio" name="type" value="{{ $i }}" @checked($i === 0)><span>{{ $type['name'] }}</span></label>@endforeach</div>
        @if(count($quote['levels']))
        <div class="qd-label">Design level</div>
        <div class="qd-opts">@foreach($quote['levels'] as $i => $level)<label class="qd-opt"><input type="radio" name="level" value="{{ $i }}" @checked($i === 0)><span>{{ $level['name'] }}</span></label>@endforeach</div>
        @endif
      </fieldset>
      <fieldset data-step="Choose pages and features" hidden>
        <div class="qd-pages"><div><b>Number of pages</b><small>Home, about, services and so on</small></div><div class="qd-count"><button type="button" data-pages="-1" aria-label="Fewer pages"><x-icon name="minus" size="16"/></button><output data-q="pages">{{ $quote['pages'] }}</output><button type="button" data-pages="1" aria-label="More pages"><x-icon name="plus" size="16"/></button></div></div>
        @if(count($quote['options']))
        <div class="qd-label">Features</div>
        <div class="qd-opts">@foreach($quote['options'] as $i => $option)<label class="qd-opt is-check"><input type="checkbox" name="option" value="{{ $i }}" @checked(!empty($option['on']))><span>{{ $option['name'] }}</span></label>@endforeach</div>
        @endif
      </fieldset>
      <fieldset data-step="See every line" hidden>
        <dl class="qd-lines" data-q="summary"></dl>
        <div class="qd-total"><span>Total</span><b data-q="total2"></b></div>
        <p class="qd-note">Send this to us and we'll confirm the final price in writing before any work starts.</p>
      </fieldset>
    </div>
    <footer><button type="button" class="qd-back" data-quote-back hidden>Back</button><button type="button" class="qt-go" data-quote-next><span>Continue</span> <x-icon name="arrow-right" size="16" stroke="2.2"/></button></footer>
  </form>
</dialog>
<script type="application/json" id="quote-data">{!! json_encode(\Illuminate\Support\Arr::only($quote, ['currency', 'types', 'levels', 'page_price', 'pages', 'options']) + ['contact' => route('contact')], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
