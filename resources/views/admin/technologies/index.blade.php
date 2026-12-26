@extends('admin.layouts.app')
@section('title', 'Technology Logos')
@section('content')
<div class="page-actions"><p>Upload a logo once and it appears on every service page that lists that technology. Spelling differences such as Node.js and NodeJS share one logo. Choose which technologies a service lists on its edit page.</p></div>

<form method="POST" action="{{ route('admin.technologies.store') }}" enctype="multipart/form-data" class="card" style="margin-bottom:20px">
    @csrf
    <div class="card-head"><div class="card-title"><x-icon name="upload"/> Add a logo</div></div>
    <div class="card-body tech-add">
        <div><label class="form-label" for="tname">Technology</label><input class="form-control" id="tname" name="name" list="tech-missing" value="{{ old('name') }}" required placeholder="React"></div>
        <div><label class="form-label" for="tlogo">Logo (PNG, SVG, WebP or JPG)</label><input class="form-control" id="tlogo" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.svg" required></div>
        <button class="btn btn-primary"><x-icon name="plus" :size="16"/> Add logo</button>
        <datalist id="tech-missing">@foreach($missing as $tech)<option value="{{ $tech['name'] }}">@endforeach</datalist>
    </div>
    @if($missing->count())
    <div class="card-footer">
        <div style="margin-bottom:10px">{{ $missing->count() }} {{ $missing->count() === 1 ? 'technology on your service pages has' : 'technologies on your service pages have' }} no logo yet. Pick one:</div>
        <div class="row" style="gap:8px">@foreach($missing as $tech)<button type="button" class="chip" data-fill="{{ $tech['name'] }}">{{ $tech['name'] }}</button>@endforeach</div>
    </div>
    @endif
</form>

<div class="card">
    <div class="card-head"><div class="card-title">Logos <span class="badge badge-purple">{{ $technologies->count() }}</span></div></div>
    @forelse($technologies as $tech)
    @php $where = array_keys($used[\App\Models\Technology::key($tech->name)]['services'] ?? []); @endphp
    <details class="list-edit">
        <summary class="list-row">
            <span class="logo-tile"><img src="{{ asset('storage/'.$tech->logo) }}" alt=""></span>
            <span class="grow"><b>{{ $tech->name }}</b><small>{{ $where ? 'Used on: '.implode(', ', $where) : 'Not listed on any service yet' }}</small></span>
            <span class="btn btn-ghost btn-sm">Edit</span>
        </summary>
        <form method="POST" action="{{ route('admin.technologies.update', $tech) }}" enctype="multipart/form-data" class="card-body tech-add">
            @csrf @method('PUT')
            <div><label class="form-label">Technology</label><input class="form-control" name="name" value="{{ $tech->name }}" required></div>
            <div><label class="form-label">Replace logo</label><input class="form-control" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.svg"></div>
            <div class="row"><button class="btn btn-primary">Save</button><button class="btn btn-ghost" form="del-t{{ $tech->id }}">Delete</button></div>
        </form>
        <form method="POST" id="del-t{{ $tech->id }}" action="{{ route('admin.technologies.destroy', $tech) }}" data-confirm="Delete the {{ $tech->name }} logo?">@csrf @method('DELETE')</form>
    </details>
    @empty
    <div class="empty"><x-icon name="cpu" :size="34"/><b>No logos yet</b>Until you add one, a technology shows its initials in the same size box.</div>
    @endforelse
</div>
@endsection
@section('scripts')<script>document.querySelectorAll('[data-fill]').forEach(function(b){b.onclick=function(){var i=document.getElementById('tname');i.value=b.dataset.fill;document.getElementById('tlogo').click()}})</script>@endsection
