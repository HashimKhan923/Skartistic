@extends('admin.layouts.app')
@section('title', 'Announcement Bar')
@section('content')
@php
    $a = $editing ?? new \App\Models\Announcement(['bg_color' => '#2c2464', 'text_color' => '#ffffff', 'link_color' => '#d9d5fb', 'align' => 'center', 'is_dismissible' => true, 'is_published' => true, 'sort_order' => 0]);
    $v = fn ($field) => old($field, $a->$field);
    $check = fn ($field) => session()->hasOldInput() ? (bool) old($field) : $a->$field;
@endphp
<div class="page-actions">
    <p>A thin bar at the very top of every page, above the menu. With more than one published announcement, visitors see them one after another.</p>
    <form method="POST" action="{{ route('admin.announcements.enable') }}">
        @csrf <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
        <button class="toggle {{ $enabled ? 'on' : '' }}" role="switch" aria-checked="{{ $enabled ? 'true' : 'false' }}"><i></i> Bar is {{ $enabled ? 'on' : 'off' }}</button>
    </form>
</div>

<form method="POST" class="card" id="ann-form" action="{{ $editing ? route('admin.announcements.update', $editing) : route('admin.announcements.store') }}">
    @csrf @if($editing) @method('PUT') @endif
    <div class="card-head"><div class="card-title"><x-icon name="megaphone"/> {{ $editing ? 'Edit announcement' : 'New announcement' }}</div>
        @if($editing)<a href="{{ route('admin.announcements.index') }}" class="btn btn-ghost btn-sm">Cancel editing</a>@endif</div>
    <div class="card-body">
        <div class="form-label">Live preview</div>
        <div class="ann-prev" id="ann-prev"><span><b data-p="message"></b> <u data-p="link_text"></u></span><i data-p="close"><x-icon name="x" :size="15"/></i></div>
        <div class="form-group">
            <label class="form-label" for="message">Text <span class="req">*</span></label>
            <input class="form-control" id="message" name="message" maxlength="300" required value="{{ $v('message') }}" placeholder="We are taking on two new projects this month.">
        </div>
        <div class="form-grid">
            <div class="form-group"><label class="form-label" for="link_text">Link text</label><input class="form-control" id="link_text" name="link_text" maxlength="80" value="{{ $v('link_text') }}" placeholder="Book a call"></div>
            <div class="form-group"><label class="form-label" for="link_url">Link address</label><input class="form-control" id="link_url" name="link_url" value="{{ $v('link_url') }}" placeholder="/contact or https://…"></div>
        </div>
        <div class="form-grid-3">
            @foreach(['bg_color' => 'Background colour', 'text_color' => 'Text colour', 'link_color' => 'Link colour'] as $field => $label)
            <div class="form-group"><label class="form-label" for="{{ $field }}">{{ $label }}</label>
                <div class="row" style="flex-wrap:nowrap"><input type="color" class="swatch" id="{{ $field }}" name="{{ $field }}" value="{{ $v($field) }}"><input class="form-control hex" data-for="{{ $field }}" value="{{ $v($field) }}" maxlength="7" aria-label="{{ $label }} code"></div>
            </div>
            @endforeach
        </div>
        <p class="form-hint" id="contrast" style="margin:-12px 0 20px" aria-live="polite"></p>
        <div class="form-grid-3">
            <div class="form-group"><label class="form-label" for="align">Alignment</label><select class="form-control" id="align" name="align"><option value="center" @selected($v('align') === 'center')>Centre</option><option value="left" @selected($v('align') === 'left')>Left</option></select></div>
            <div class="form-group"><label class="form-label" for="starts_at">Show from (optional, Pakistan time)</label><input type="datetime-local" class="form-control" id="starts_at" name="starts_at" value="{{ old('starts_at', $a->starts_at?->format('Y-m-d\TH:i')) }}"></div>
            <div class="form-group"><label class="form-label" for="ends_at">Hide after (optional, Pakistan time)</label><input type="datetime-local" class="form-control" id="ends_at" name="ends_at" value="{{ old('ends_at', $a->ends_at?->format('Y-m-d\TH:i')) }}"></div>
        </div>
        <div class="row" style="gap:28px">
            <label class="toggle"><input type="checkbox" name="is_published" value="1" @checked($check('is_published'))><i></i> Published</label>
            <label class="toggle"><input type="checkbox" name="is_dismissible" id="is_dismissible" value="1" @checked($check('is_dismissible'))><i></i> Visitors can close it</label>
            <label class="row muted" style="font-size:14px">Order <input type="number" name="sort_order" class="form-control" style="width:90px" value="{{ $v('sort_order') ?? 0 }}"></label>
        </div>
    </div>
    <div class="card-footer"><button class="btn btn-primary"><x-icon name="save" :size="16"/> {{ $editing ? 'Save announcement' : 'Add announcement' }}</button></div>
</form>

<div class="card" style="margin-top:20px">
    <div class="card-head"><div class="card-title">All announcements</div></div>
    @forelse($announcements as $item)
    <div class="list-row">
        <span class="ann-chip" style="background:{{ $item->bg_color }};color:{{ $item->text_color }}">Aa</span>
        <div class="grow"><b>{{ $item->message }}</b>
            <small>{{ $item->link_text ? 'Link: '.$item->link_text : 'No link' }}@if($item->ends_at) · until {{ $item->ends_at->format('j M Y, H:i') }} @endif</small></div>
        <span class="badge {{ $enabled && in_array($item->id, $liveIds) ? 'badge-ok' : 'badge-yellow' }}">{{ ! $item->is_published ? 'Draft' : (in_array($item->id, $liveIds) ? ($enabled ? 'Live' : 'Bar is off') : ($item->starts_at?->isFuture() ? 'Scheduled' : 'Ended')) }}</span>
        <form method="POST" action="{{ route('admin.announcements.toggle', $item) }}">@csrf<button class="btn btn-ghost btn-sm">{{ $item->is_published ? 'Unpublish' : 'Publish' }}</button></form>
        <a href="{{ route('admin.announcements.index', ['edit' => $item->id]) }}" class="icon-btn" aria-label="Edit"><x-icon name="pen" :size="16"/></a>
        <form method="POST" action="{{ route('admin.announcements.destroy', $item) }}" data-confirm="Delete this announcement?">@csrf @method('DELETE')<button class="icon-btn danger" aria-label="Delete"><x-icon name="trash" :size="16"/></button></form>
    </div>
    @empty
    <div class="empty"><x-icon name="megaphone" :size="34"/><b>No announcements yet</b>Write one above and it appears at the top of the website.</div>
    @endforelse
</div>
@endsection
@section('scripts')
<script>
(function(){
  var f=document.getElementById('ann-form'),p=document.getElementById('ann-prev'),q=function(n){return p.querySelector('[data-p='+n+']')};
  function lum(h){var c=[1,3,5].map(function(i){var v=parseInt(h.substr(i,2),16)/255;return v<=.03928?v/12.92:Math.pow((v+.055)/1.055,2.4)});return .2126*c[0]+.7152*c[1]+.0722*c[2]}
  function draw(){
    p.style.background=f.bg_color.value;p.style.color=f.text_color.value;p.style.textAlign=f.align.value;
    q('message').textContent=f.message.value||'Your announcement text';q('link_text').textContent=f.link_text.value;q('link_text').style.color=f.link_color.value;q('close').hidden=!f.is_dismissible.checked;
    var a=lum(f.bg_color.value),b=lum(f.text_color.value),r=(Math.max(a,b)+.05)/(Math.min(a,b)+.05),c=document.getElementById('contrast');
    c.textContent=r<4.5?'These two colours are close, so the text will be hard to read. Try a lighter or darker text colour.':'';
  }
  f.addEventListener('input',function(e){
    var t=e.target;if(t.dataset.for){if(/^#[0-9a-f]{6}$/i.test(t.value))f[t.dataset.for].value=t.value}
    else if(t.type==='color')f.querySelector('[data-for='+t.name+']').value=t.value;draw();
  });draw();
})();
</script>
@endsection
