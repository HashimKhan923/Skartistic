@extends('frontend.layouts.app')
@section('title','Contact — '.($settings['site_name']??'SK Artistic'))
@section('content')
@php
  $phone  = trim((string) ($settings['site_phone'] ?? ''));
  $digits = preg_replace('/\D/', '', $phone);
  $inPk   = str_starts_with($digits, '92');
  $ways = array_filter([
    $digits ? ['message', 'WhatsApp', $phone, 'https://wa.me/'.$digits, 'Fastest way to reach us', true] : null,
    !empty($settings['site_email']) ? ['mail', 'Email', $settings['site_email'], 'mailto:'.$settings['site_email'], 'For briefs and files', false] : null,
    $digits ? ['phone', 'Call', $phone, 'tel:'.$phone, 'Talk it through', false] : null,
  ]);
@endphp
<x-page-hero key="contact.hero" crumb="Contact" sub="Tell us about your project. We'll get back to you within 24 hours."/>
<section class="section ct-sec">
  <div class="container">
    @if($ways)
    <div class="ct-ways">
      @foreach($ways as [$icon, $label, $value, $href, $note, $blank])
      <a href="{{ $href }}" class="ct-way reveal" @if($blank) target="_blank" rel="noopener" @endif><span class="icb"><x-icon :name="$icon" size="22"/></span><span><small>{{ $label }}</small><b>{{ $value }}</b><em>{{ $note }}</em></span><x-icon name="arrow-up-right" size="18" stroke="2" class="ct-go"/></a>
      @endforeach
    </div>
    @endif
    <div class="ct-grid" id="contact-form">
      <div class="form-card ct-form">
        <div class="s-tag">{{ \App\Support\Headings::tag('contact.form') }}</div>
        <h2 class="s-h">{{ \App\Support\Headings::html('contact.form') }}</h2>
        @if(session('success'))<div class="flash-success" role="status"><span class="icon"><x-icon name="check" size="18" stroke="2.6"/></span><span class="msg">{{ session('success') }}</span></div>@endif
        @if($prefill['subject'] && !session('success'))<div class="ct-about"><x-icon name="tag" size="16"/> {{ $prefill['subject'] }}</div>@endif
        <form action="{{ route('contact.submit') }}" method="POST" class="m-form" data-busy="Sending…">
          @csrf
          <input type="hidden" name="subject" value="{{ old('subject', $prefill['subject']) }}">
          <div class="hp-field" aria-hidden="true"><label>Leave this empty<input type="text" name="company_site" tabindex="-1" autocomplete="off"></label></div>
          <div class="form-2">
            <div class="field-wrap"><label for="c-name">Your name</label><input id="c-name" type="text" name="name" required maxlength="255" autocomplete="name" class="field-input" placeholder="Full name" value="{{ old('name') }}">@error('name')<span class="field-error">{{ $message }}</span>@enderror</div>
            <div class="field-wrap"><label for="c-email">Your email</label><input id="c-email" type="email" name="email" required maxlength="255" autocomplete="email" class="field-input" placeholder="you@company.com" value="{{ old('email') }}">@error('email')<span class="field-error">{{ $message }}</span>@enderror</div>
          </div>
          <div class="field-wrap"><label for="c-phone">Phone or WhatsApp <i>Optional</i></label><input id="c-phone" type="tel" name="phone" maxlength="30" autocomplete="tel" class="field-input" placeholder="Include your country code" value="{{ old('phone') }}">@error('phone')<span class="field-error">{{ $message }}</span>@enderror</div>
          <div class="form-2">
            <div class="field-wrap">
              <label for="c-service">What do you need?</label>
              <select id="c-service" name="service" class="field-input">
                <option value="">Select a Service</option>
                @foreach($services as $s)<option value="{{ $s->title }}" {{ old('service')==$s->title?'selected':'' }}>{{ $s->title }}</option>@endforeach
                <option value="Other">Other / Not sure yet</option>
              </select>
            </div>
            <div class="field-wrap">
              <label for="c-budget">Budget range</label>
              <select id="c-budget" name="budget" class="field-input">
                <option value="">Select a Budget</option>
                <option value="<$1k" {{ old('budget')=='<$1k'?'selected':'' }}>Under $1,000</option>
                <option value="$1k-$3k" {{ old('budget')=='$1k-$3k'?'selected':'' }}>$1,000 – $3,000</option>
                <option value="$3k-$10k" {{ old('budget')=='$3k-$10k'?'selected':'' }}>$3,000 – $10,000</option>
                <option value="$10k+" {{ old('budget')=='$10k+'?'selected':'' }}>$10,000+</option>
                <option value="discuss" {{ old('budget')=='discuss'?'selected':'' }}>Let's discuss</option>
              </select>
            </div>
          </div>
          <div class="field-wrap"><label for="c-message">Tell us about it</label><textarea id="c-message" name="message" required maxlength="5000" class="field-input" rows="6" placeholder="What are you building, who is it for, and when do you need it?">{{ old('message', $prefill['message']) }}</textarea>@error('message')<span class="field-error">{{ $message }}</span>@enderror</div>
          <button type="submit" class="btn-primary ct-send"><span>Send Message</span><x-icon name="arrow-right" size="16" stroke="2"/></button>
          <p class="ct-priv"><x-icon name="lock" size="14"/> We only use your details to reply to you.</p>
        </form>
      </div>
      <aside class="ct-side">
        <div class="ct-info">
          <h3>Good to know</h3>
          <dl>
            <div><dt><x-icon name="clock" size="18"/> Reply time</dt><dd>Within 24 hours</dd></div>
            @if($inPk)<div><dt><x-icon name="globe" size="18"/> Our local time</dt><dd data-clock="Asia/Karachi">Pakistan (UTC+5)</dd></div>@endif
            @if(!empty($settings['site_address']))<div><dt><x-icon name="pin" size="18"/> Location</dt><dd>{{ $settings['site_address'] }}</dd></div>@endif
          </dl>
        </div>
        <div class="ct-brief">
          <h3>Helpful to include</h3>
          <ul><li>What your business does</li><li>What you want the website or app to achieve</li><li>Links to sites you like</li><li>Your deadline, if there is one</li></ul>
        </div>
        <div class="ct-social"><h3>Follow the studio</h3>
          @include('frontend.partials.social-links', ['links' => [
            'instagram' => $settings['social_instagram'] ?? null,
            'whatsapp'  => $settings['social_whatsapp'] ?? null,
            'youtube'   => $settings['social_youtube'] ?? null,
            'linkedin'  => $settings['social_linkedin'] ?? null,
            'twitter'   => $settings['social_twitter'] ?? null,
          ], 'variant' => 'on-light'])
        </div>
      </aside>
    </div>
  </div>
</section>
<section class="section section-alt">
  <div class="container">
    <x-sec-head key="contact.next" align="center"/>
    <ol class="ct-next">
      @foreach([['We read your message', 'A person, not a bot, reviews what you sent and replies within 24 hours.'], ['We talk it through', 'A short call to understand your goals, scope and timeline.'], ['You get a clear quote', 'An itemised proposal with a price and a schedule, before any work starts.']] as $i => [$title, $text])
      <li class="reveal"><span>{{ $i + 1 }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
      @endforeach
    </ol>
  </div>
</section>
@include('frontend.partials.faq', ['key' => 'contact.faq'])
@endsection
