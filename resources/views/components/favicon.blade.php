@php $icons = \App\Support\Favicon::current(); @endphp
@if(isset($icons['any']))
@php $ext = pathinfo($icons['any'], PATHINFO_EXTENSION); @endphp
<link rel="icon" href="{{ asset('storage/'.$icons['any']) }}" type="{{ $ext === 'svg' ? 'image/svg+xml' : 'image/x-icon' }}" sizes="any">
@elseif($icons)
@foreach(['32', '48', '192'] as $size)<link rel="icon" type="image/png" sizes="{{ $size }}x{{ $size }}" href="{{ asset('storage/'.$icons[$size]) }}">
@endforeach
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('storage/'.$icons['180']) }}">
@endif
