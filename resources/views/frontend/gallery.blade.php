@extends('frontend.layouts.app')
@section('title','Gallery — '.($settings['site_name']??'SK Artistic'))
@section('content')
<x-page-hero key="gallery.hero" crumb="Gallery" :crumbs="['Portfolio' => route('portfolio')]" sub="A closer look at our creative work."/>
<section class="section" style="padding-top:60px">
  <div class="container">
    @if($images->count())
    <div class="g45-grid">
      @foreach($images as $image)
      <button type="button" class="g45-item" aria-label="Enlarge {{ $image->caption ?: 'gallery image' }}" data-cursor="Zoom" onclick="openLightbox('{{ asset('storage/'.$image->image) }}')">
        <img src="{{ asset('storage/'.$image->image) }}" alt="{{ $image->caption ?: 'Gallery image' }}" loading="lazy">
        @if($image->caption)<span class="g45-cap">{{ $image->caption }}</span>@endif
      </button>
      @endforeach
    </div>
    @else
    <x-empty icon="images" title="Coming soon" text="We're preparing this gallery. See our projects in the meantime." :href="route('portfolio')" label="View Projects"/>
    @endif
  </div>
</section>
<div id="lightbox" role="dialog" aria-modal="true" aria-label="Image preview" onclick="if(event.target===this)closeLightbox()" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:99999;align-items:center;justify-content:center">
  <img id="lb-img" alt="" style="max-width:90vw;max-height:90vh;object-fit:contain">
  <button type="button" class="lb-close" aria-label="Close preview" onclick="closeLightbox()"><x-icon name="x" size="18"/></button>
</div>
@endsection
