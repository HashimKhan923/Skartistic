@extends('admin.ops.layout')
@php $r = $release; $v = fn ($k) => old($k, $r->$k instanceof \Carbon\Carbon ? $r->$k->toDateString() : $r->$k); @endphp
@section('title', $r->exists ? 'Edit '.$r->version : 'Add release')
@section('content')
<form method="POST" action="{{ $r->exists ? route('admin.releases.update', $r) : route('admin.releases.store') }}" class="card" style="max-width:920px">@csrf @if($r->exists) @method('PUT') @endif
    <div class="card-body form-grid" style="row-gap:0">
        @if($r->exists)<input type="hidden" name="project_id" value="{{ $r->project_id }}">@else<div class="form-group"><label class="form-label" for="project_id">Project <span class="req">*</span></label><select class="form-control" id="project_id" name="project_id" data-picker required><option value="">Choose a project</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected((string) $v('project_id') === (string) $p->id)>{{ $p->name }}</option>@endforeach</select></div>@endif
        <div class="form-group"><label class="form-label" for="version">Version <span class="req">*</span></label><input class="form-control" id="version" name="version" value="{{ $v('version') }}" required maxlength="40" placeholder="1.4.0"></div>
        <div class="form-group"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ $v('name') }}" maxlength="255" placeholder="Faster checkout"></div>
        <div class="form-group"><label class="form-label" for="type">Type</label><select class="form-control" id="type" name="type">@foreach(config('ops.release_types') as $k => $l)<option value="{{ $k }}" @selected($v('type') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="developer_id">Developer</label><select class="form-control" id="developer_id" name="developer_id" data-picker><option value="">Not chosen</option>@foreach($team as $p)<option value="{{ $p->id }}" @selected((string) $v('developer_id') === (string) $p->id)>{{ $p->name }}{{ $p->designation ? ' ('.$p->designation.')' : '' }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="target_date">Target date</label><input class="form-control" id="target_date" type="date" name="target_date" value="{{ $v('target_date') }}"></div>
        <div class="form-group wide"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3">{{ $v('description') }}</textarea></div>
        <div class="form-section-title wide" style="margin-bottom:14px"><x-icon name="file-text" :size="17"/> Release notes</div>
        @foreach(config('ops.release_notes') as $k => $l)<div class="form-group"><label class="form-label" for="n-{{ $k }}">{{ $l }}</label><textarea class="form-control" id="n-{{ $k }}" name="notes[{{ $k }}]" rows="3" placeholder="{{ $k === 'affects' ? '1.2.0 to 1.3.1' : 'One on each line' }}">{{ old("notes.$k", $r->notes[$k] ?? '') }}</textarea></div>@endforeach
    </div><div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save</button><a class="btn btn-ghost" href="{{ $r->exists ? $r->activityUrl() : route('admin.releases.index') }}">Cancel</a></div></form>
@endsection
