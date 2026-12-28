@extends('admin.layouts.app')
@section('title', $role->exists ? $role->name.' role' : 'Add role')
@section('content')
@php $has = old('permissions', $role->permissions); $scopes = old('scopes', $role->scopes); @endphp
@if($locked)<div class="alert">You can look at this role but not change it. Nobody can change their own role or one with more access than they have.</div>@endif
<form method="POST" action="{{ $role->exists ? route('admin.access.roles.update', $role) : route('admin.access.roles.store') }}">@csrf @if($role->exists)@method('PUT')@endif
<fieldset class="plain" @disabled($locked)>
<div class="card" style="margin-bottom:20px"><div class="card-body form-grid" style="row-gap:0">
    <div class="form-group" style="margin:0"><label class="form-label" for="name">Role name <span class="req">*</span></label><input class="form-control" id="name" name="name" value="{{ old('name', $role->name) }}" required maxlength="80"></div>
    <div class="form-group" style="margin:0"><label class="form-label" for="desc">Description</label><input class="form-control" id="desc" name="description" value="{{ old('description', $role->description) }}"></div>
</div></div>
@foreach(collect(config('access.sections'))->groupBy('group', true) as $group => $sections)
<div class="card" style="margin-bottom:20px"><div class="card-head"><div class="card-title">{{ $group }}</div></div>
    @foreach($sections as $key => $s)
    <div class="perm">
        <div class="perm-name"><b>{{ $s['label'] }}</b>@if(!empty($s['hint']))<small>{{ $s['hint'] }}</small>@endif
            @if(!empty($s['scoped']))<select class="form-control" name="scopes[{{ $key }}]" aria-label="Which {{ strtolower($s['label']) }}"><option value="all">All records</option><option value="assigned" @selected(($scopes[$key] ?? 'all') === 'assigned')>Assigned or shared only</option></select>@endif</div>
        <div class="pills">@foreach($s['actions'] as $a)<label class="pill"><input type="checkbox" name="permissions[]" value="{{ $key }}.{{ $a }}" @checked(in_array("$key.$a", $has)) @disabled(! in_array("$key.$a", $own))><span>{{ config("access.actions.$a") }}</span></label>@endforeach</div>
    </div>
    @endforeach
</div>
@endforeach
@unless($locked)
<div class="card sticky-save"><div class="card-footer row">
    @if($role->exists)<input class="form-control grow" name="reason" placeholder="Reason for the change (optional)" aria-label="Reason for the change">@endif
    <button class="btn btn-primary">Save role</button><a class="btn btn-ghost" href="{{ route('admin.access.users.index') }}">Cancel</a></div></div>
@endunless
</fieldset></form>
@if($role->exists && ! $locked)<form method="POST" action="{{ route('admin.access.roles.destroy', $role) }}" data-confirm="Delete the {{ $role->name }} role?" style="margin-top:16px">@csrf @method('DELETE')<button class="btn btn-ghost">Delete role</button></form>@endif
@endsection
