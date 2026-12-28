@extends('admin.layouts.app')
@section('styles')@foreach(['finance', 'ops', 'knowledge', 'email', 'notices'] as $css)<link rel="stylesheet" href="{{ \App\Support\Asset::url("css/$css.css") }}">@endforeach @endsection
@section('scripts')@foreach(['finance', 'notices'] as $js)<script src="{{ \App\Support\Asset::url("js/$js.js") }}"></script>@endforeach @endsection
