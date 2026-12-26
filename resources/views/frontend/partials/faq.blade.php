{{-- The one FAQ section used on every page. $key picks the heading from Admin > Section Headings. --}}
@if(isset($faqs) && $faqs->count())
@php $faqShown = 7; $faqId = 'faq-'.\Illuminate\Support\Str::slug($key); @endphp
<section class="section faq-sec {{ $class ?? '' }}" id="faq">
  <div class="container faq-grid">
    <div class="faq-side">
      <x-sec-head :key="$key" :fallback="$fallback ?? null" :tag="$tag ?? null" :sub="$sub ?? 'Straight answers to what clients ask us most.'"/>
      <div class="faq-ask reveal">
        <span class="faq-ask-ico"><x-icon name="message" size="20"/></span>
        <div><b>Something else on your mind?</b><p>Ask us directly. A person replies within 24 hours.</p>
        <a href="{{ request()->routeIs('contact') ? '#contact-form' : route('contact') }}">Ask a question <x-icon name="arrow-right" size="15" stroke="2.2"/></a></div>
      </div>
    </div>
    <div class="faq-list">
      @foreach($faqs as $i => $faq)
      <div class="faq-item {{ $loop->first ? 'active' : '' }}" @if($loop->index >= $faqShown) hidden @endif>
        <h3><button type="button" class="faq-q-btn" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="{{ $faqId.'-'.$loop->index }}"><span class="faq-question">{{ $faq->question }}</span><span class="faq-icon-wrap" aria-hidden="true"></span></button></h3>
        <div class="faq-answer" id="{{ $faqId.'-'.$loop->index }}"><div><p>{!! nl2br(e($faq->answer)) !!}</p></div></div>
      </div>
      @endforeach
      @if($faqs->count() > $faqShown)
      <button type="button" class="faq-more" data-faq-more>Show {{ $faqs->count() - $faqShown }} more {{ \Illuminate\Support\Str::plural('question', $faqs->count() - $faqShown) }} <x-icon name="chevron-down" size="16" stroke="2.2"/></button>
      @endif
    </div>
  </div>
</section>
@endif
