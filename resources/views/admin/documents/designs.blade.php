@extends('admin.layouts.app')
@section('title', 'A4 Design')
@section('styles')<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/documents.css') }}">@endsection
@section('banner')
@include('admin.documents.nav')
<div class="doc-title"><div class="grow"><h1>A4 Design</h1><p>Upload your A4 page with its header, footer and logo. It is used exactly as it is behind every document, and text stays inside the margins you set.</p></div></div>
@endsection
@section('content')
<div class="design-grid">
@foreach($slots as $slot => $label)
@php $des = $designs[$slot] ?? []; $m = array_replace($margins, $des['margins'] ?? []); @endphp
<form method="POST" action="{{ route('admin.documents.designs.update', $slot) }}" enctype="multipart/form-data" class="card design">
    @csrf @method('PUT')
    <div class="card-head"><div class="card-title">{{ $label }}</div>@if(!empty($des['image']))<span class="badge badge-ok">Design set</span>@elseif($slot !== 'default')<span class="badge badge-yellow">Uses "All documents"</span>@endif</div>
    <div class="card-body design-body">
        <div class="a4-mini" style="--t:{{ $m['top'] / 297 * 100 }}%;--r:{{ $m['right'] / 210 * 100 }}%;--b:{{ $m['bottom'] / 297 * 100 }}%;--l:{{ $m['left'] / 210 * 100 }}%">@if(!empty($des['image']))<img src="{{ asset('storage/'.$des['image']) }}" alt="">@endif<i><span>Text area</span></i></div>
        <div>
            <label class="form-label">A4 page (PNG or JPG, 2480 × 3508 px is ideal)</label><input class="form-control" type="file" name="image" accept=".png,.jpg,.jpeg,.webp">
            @if(!empty($des['image']))<label class="form-check"><input type="checkbox" name="remove_image" value="1"> <span>Remove this design</span></label>@endif
            <div class="form-label" style="margin-top:16px">Margins (mm)</div>
            <div class="margins">@foreach(['top', 'right', 'bottom', 'left'] as $side)<label>{{ ucfirst($side) }}<input class="form-control" type="number" step="any" min="0" max="150" name="margins[{{ $side }}]" value="{{ $m[$side] }}" data-side="{{ $side }}" required></label>@endforeach</div>
            <label class="form-check" style="margin:14px 0"><input type="checkbox" name="show_heading" value="1" @checked($des['show_heading'] ?? true)> <span>Print the document name (Invoice, Quotation…) at the top</span></label>
            <button class="btn btn-primary">Save design</button>
        </div>
    </div>
</form>
@endforeach
</div>
@endsection
@section('scripts')
<script>
document.querySelectorAll('.design').forEach(function(f){
  var a=f.querySelector('.a4-mini');
  f.addEventListener('input',function(e){var s=e.target.dataset.side;if(s)a.style.setProperty('--'+s[0],(+e.target.value||0)/(s==='top'||s==='bottom'?297:210)*100+'%')});
  f.image.addEventListener('change',function(){if(!this.files[0])return;var i=a.querySelector('img')||a.insertBefore(new Image(),a.firstChild);i.src=URL.createObjectURL(this.files[0])});
});
</script>
@endsection
