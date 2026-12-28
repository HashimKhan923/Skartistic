@extends('admin.layouts.app')
@section('styles')@foreach(['finance', 'ops', 'knowledge', 'email', 'notices', 'assistant'] as $css)<link rel="stylesheet" href="{{ \App\Support\Asset::url("css/$css.css") }}">@endforeach @endsection
@section('scripts')<script src="{{ \App\Support\Asset::url('js/assistant.js') }}"></script>@endsection
