@extends('admin.layouts.app')
@section('title', isset($page) ? 'Edit Page' : 'Add Page')
@section('content')
<div class="card">
    <div class="card-head">
        <div class="card-title">{{ isset($page) ? 'Edit Page' : 'New Page' }}</div>
        <a href="{{ route('admin.pages.index') }}" class="btn btn-ghost btn-sm">Back</a>
    </div>
    <form method="POST" action="{{ isset($page) ? route('admin.pages.update', $page) : route('admin.pages.store') }}">
        @csrf
        @if(isset($page)) @method('PUT') @endif
        <div class="card-body">
        <div class="form-group">
            <label class="form-label">Page Title *</label>
            <input class="form-control" type="text" name="title" value="{{ old('title', $page->title ?? '') }}" required>
        </div>
        <div class="form-group">
            <label class="form-label">Content (HTML supported)</label>
            <textarea class="form-control" name="content" rows="16">{{ old('content', $page->content ?? '') }}</textarea>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">Meta Title</label>
                <input class="form-control" type="text" name="meta_title" value="{{ old('meta_title', $page->meta_title ?? '') }}">
            </div>
            <div class="form-group">
                <label class="form-label">Meta Description</label>
                <input class="form-control" type="text" name="meta_description" value="{{ old('meta_description', $page->meta_description ?? '') }}">
            </div>
            <div class="form-group">
                <label class="form-label">Menu Order (for sorting)</label>
                <input class="form-control" type="number" name="menu_order" value="{{ old('menu_order', $page->menu_order ?? 0) }}">
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px 24px;margin-bottom:20px">
            <label class="form-check">
                <input type="checkbox" name="is_published" value="1" {{ old('is_published', $page->is_published ?? true) ? 'checked' : '' }}>
                Published
            </label>
            <label class="form-check">
                <input type="checkbox" name="show_in_menu" value="1" {{ old('show_in_menu', $page->show_in_menu ?? false) ? 'checked' : '' }}>
                Show in Navigation Menu
            </label>
        </div>
        <button type="submit" class="btn btn-primary"><x-icon name="save" :size="16"/> Save Page</button>
        </div>
    </form>
</div>
@endsection