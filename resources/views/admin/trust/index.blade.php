@extends('admin.layouts.app')
@section('title', 'Verified & Partners')
@section('content')
<div class="page-actions">
    <p>The homepage section under Our Clients. A group appears on the website once it has at least one visible logo. Every logo is fitted into the same size box and never stretched. PNG with a transparent background or SVG works best.</p>
    <a href="{{ route('home') }}#trust" target="_blank" rel="noopener" class="btn btn-ghost">View section</a>
</div>
@foreach($groups as $group)
<div class="card" style="margin-bottom:20px" id="g{{ $group->id }}">
    <form method="POST" action="{{ route('admin.trust.groups.update', $group) }}" class="card-head group-head">
        @csrf @method('PUT')
        <span class="note-ico"><x-icon :name="$group->icon" :size="19"/></span>
        <input class="form-control grow" name="title" value="{{ $group->title }}" required aria-label="Group title">
        <select class="form-control" name="icon" aria-label="Icon" style="width:auto">@foreach($icons as $icon)<option value="{{ $icon }}" @selected($icon === $group->icon)>{{ ucfirst(str_replace('-', ' ', $icon)) }}</option>@endforeach</select>
        <input class="form-control" type="number" name="sort_order" value="{{ $group->sort_order }}" aria-label="Order" title="Order" style="width:80px">
        <button class="btn btn-ghost btn-sm">Save group</button>
        <button class="icon-btn danger" form="del-g{{ $group->id }}" aria-label="Delete group"><x-icon name="trash" :size="16"/></button>
    </form>
    <form method="POST" id="del-g{{ $group->id }}" action="{{ route('admin.trust.groups.destroy', $group) }}" data-confirm="Delete this group and all its logos?">@csrf @method('DELETE')</form>
    @foreach($group->items as $item)
    <details class="list-edit">
        <summary class="list-row">
            <span class="logo-tile"><img src="{{ asset('storage/'.$item->logo) }}" alt=""></span>
            <span class="grow"><b>{{ $item->name }}</b><small>{{ $item->subtitle ?: 'No subtitle' }}</small></span>
            <span class="badge {{ $item->is_published ? 'badge-ok' : 'badge-yellow' }}">{{ $item->is_published ? 'Shown' : 'Hidden' }}</span>
            <span class="btn btn-ghost btn-sm">Edit</span>
        </summary>
        <form method="POST" action="{{ route('admin.trust.items.update', $item) }}" enctype="multipart/form-data" class="card-body">
            @csrf @method('PUT')
            @include('admin.trust.fields', ['item' => $item])
            <div class="row"><button class="btn btn-primary">Save logo</button><button class="btn btn-ghost" form="del-i{{ $item->id }}">Delete</button></div>
        </form>
        <form method="POST" id="del-i{{ $item->id }}" action="{{ route('admin.trust.items.destroy', $item) }}" data-confirm="Delete {{ $item->name }}?">@csrf @method('DELETE')</form>
    </details>
    @endforeach
    <details class="list-edit" @if($group->items->isEmpty()) open @endif>
        <summary class="add-row"><x-icon name="plus" :size="17"/> Add a logo to {{ $group->title }}</summary>
        <form method="POST" action="{{ route('admin.trust.items.store') }}" enctype="multipart/form-data" class="card-body">
            @csrf
            @include('admin.trust.fields', ['item' => null])
            <button class="btn btn-primary"><x-icon name="plus" :size="16"/> Add logo</button>
        </form>
    </details>
</div>
@endforeach
<form method="POST" action="{{ route('admin.trust.groups.store') }}" class="card card-body row">
    @csrf <input type="hidden" name="icon" value="star"><input type="hidden" name="sort_order" value="{{ $groups->max('sort_order') + 1 }}">
    <input class="form-control grow" name="title" placeholder="New group, for example Certifications" required aria-label="New group title">
    <button class="btn btn-ghost">Add group</button>
</form>
@endsection
