@extends('admin.layouts.app')
@section('title', 'Section Headings')
@section('content')
<div class="page-actions"><p>Change the words and colours of every heading on the website. A heading is made of parts, and each part can have its own colour. "Brand" follows the site's purple in light and dark mode.</p>
    <input class="form-control" id="h-find" type="search" placeholder="Find a heading" aria-label="Find a heading" style="max-width:280px"></div>
@foreach($groups as $group => $headings)
<div class="card h-group" style="margin-bottom:18px">
    <div class="card-head"><div class="card-title">{{ $group }}</div></div>
    @foreach($headings as $key => $h)
    <details class="list-edit h-item" data-find="{{ strtolower($group.' '.$h['label'].' '.implode('', array_column($h['current']['parts'], 0))) }}" @if(session('open') === $key) open @endif>
        <summary class="list-row"><span class="grow"><small>{{ $h['label'] }}</small><b class="h-mini {{ str_ends_with($key, '.cta') ? 'is-dark' : '' }}">@foreach($h['current']['parts'] as [$text, $color])<span style="{{ $color === 'accent' ? 'color:var(--h-accent)' : ($color ? 'color:'.$color : '') }}">{{ $text }}</span>@endforeach</b></span>
            @if($h['edited'])<span class="badge badge-purple">Edited</span>@endif<span class="btn btn-ghost btn-sm">Edit</span></summary>
        <form method="POST" action="{{ route('admin.headings.update', $key) }}" class="card-body h-form" data-repeat>
            @csrf @method('PUT')
            <div class="h-prev {{ str_ends_with($key, '.cta') ? 'is-dark' : '' }}"><small data-tag></small><div data-out></div></div>
            <div class="form-group"><label class="form-label">Small label above the heading</label><input class="form-control" name="tag" maxlength="80" value="{{ $h['current']['tag'] }}" placeholder="None"></div>
            <div class="form-label">Heading parts</div>
            <div data-rows>@foreach($h['current']['parts'] as $i => [$text, $color])@include('admin.headings.part', ['i' => $i, 'text' => $text, 'color' => $color, 'space' => str_ends_with($text, ' ')])@endforeach</div>
            <template>@include('admin.headings.part', ['i' => '__i__', 'text' => '', 'color' => null, 'space' => true])</template>
            <div class="row between" style="margin-top:14px">
                <button type="button" class="btn btn-ghost btn-sm" data-add><x-icon name="plus" :size="15"/> Add part</button>
                <div class="row">@if($h['edited'])<button class="btn btn-ghost" form="reset-{{ $loop->parent->index }}-{{ $loop->index }}">Restore original</button>@endif<button class="btn btn-primary"><x-icon name="save" :size="16"/> Publish heading</button></div>
            </div>
        </form>
        @if($h['edited'])<form method="POST" id="reset-{{ $loop->parent->index }}-{{ $loop->index }}" action="{{ route('admin.headings.destroy', $key) }}" data-confirm="Go back to the original heading?">@csrf @method('DELETE')</form>@endif
    </details>
    @endforeach
</div>
@endforeach
@endsection
@section('scripts')
<script>
(function(){
  document.querySelectorAll('.h-form').forEach(function(f){
    function draw(){
      var out=f.querySelector('[data-out]');out.textContent='';f.querySelector('[data-tag]').textContent=f.tag.value;
      f.querySelectorAll('[data-row]').forEach(function(r){
        var s=document.createElement('span'),mode=r.querySelector('[data-mode]').value,c=r.querySelector('[data-color]'),pick=r.querySelector('.swatch');
        pick.hidden=mode!=='custom';c.value=mode==='custom'?pick.value:mode;
        s.textContent=r.querySelector('[data-text]').value+(r.querySelector('[data-space]').checked?' ':'');
        s.style.color=mode==='accent'?'var(--h-accent)':mode==='custom'?pick.value:'';out.append(s);
      });
    }
    f.addEventListener('input',draw);f.addEventListener('change',draw);draw();
  });
  document.getElementById('h-find').addEventListener('input',function(){
    var q=this.value.trim().toLowerCase();
    document.querySelectorAll('.h-item').forEach(function(i){i.hidden=q&&i.dataset.find.indexOf(q)<0});
    document.querySelectorAll('.h-group').forEach(function(g){g.hidden=!g.querySelector('.h-item:not([hidden])')});
  });
})();
</script>
@endsection
