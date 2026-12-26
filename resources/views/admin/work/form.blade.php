@extends('admin.layouts.app')
@section('title', ($record->exists ? 'Edit ' : 'Add ').strtolower($meta['one']))
@section('content')
@php
    $m = $meta['key'];
    $fields = [
        'clients' => [['name', 'Name', 'text', true], ['company', 'Company'], ['email', 'Email', 'email'], ['phone', 'Phone', 'tel'], ['address', 'Address', 'area'], ['notes', 'Private notes', 'area']],
        'projects' => [['name', 'Project name', 'text', true], ['client_id', 'Client', $clients->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->company ? ' ('.$c->company.')' : '')])->all()], ['status', 'Status', \App\Models\Project::STATUSES], ['start_date', 'Start date', 'date'], ['deadline', 'Deadline', 'date'], ['description', 'Description', 'area']],
        'tasks' => [['title', 'Task', 'text', true], ['project_id', 'Project', $projects->pluck('name', 'id')->all()], ['status', 'Status', \App\Models\Task::STATUSES], ['priority', 'Priority', \App\Models\Task::PRIORITIES], ['due_date', 'Due date', 'date'], ['notes', 'Notes', 'area']],
    ][$m];
    $defaults = ['status' => $m === 'projects' ? 'active' : 'todo', 'priority' => 'normal'];
@endphp
<form method="POST" action="{{ $record->exists ? route('admin.work.update', [$m, $record->id]) : route('admin.work.store', $m) }}" class="card" style="max-width:860px">
    @csrf @if($record->exists) @method('PUT') @endif
    <div class="card-head"><div class="card-title"><x-icon :name="$meta['icon']"/> {{ $meta['one'] }} details</div><a href="{{ route('admin.work.index', $m) }}" class="btn btn-ghost btn-sm">Back to {{ strtolower($meta['many']) }}</a></div>
    <div class="card-body form-grid" style="row-gap:0">
        @foreach($fields as $f)
        @php [$name, $label, $type, $req] = $f + [2 => 'text', 3 => false]; $value = old($name, $record->$name ?? $defaults[$name] ?? ''); if ($value instanceof \Carbon\Carbon) $value = $value->format('Y-m-d'); @endphp
        <div class="form-group" @if($type === 'area') style="grid-column:1/-1" @endif>
            <label class="form-label" for="f-{{ $name }}">{{ $label }} @if($req)<span class="req">*</span>@endif</label>
            @if(is_array($type))
            <select class="form-control" id="f-{{ $name }}" name="{{ $name }}">@if(str_ends_with($name, '_id'))<option value="">None</option>@endif @foreach($type as $k => $l)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $l }}</option>@endforeach</select>
            @elseif($type === 'area')<textarea class="form-control" id="f-{{ $name }}" name="{{ $name }}" rows="3" style="min-height:90px">{{ $value }}</textarea>
            @else<input class="form-control" id="f-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @required($req)>@endif
        </div>
        @endforeach
    </div>
    <div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save {{ strtolower($meta['one']) }}</button><a href="{{ route('admin.work.index', $m) }}" class="btn btn-ghost">Cancel</a>
        @if($record->exists && $m === 'projects')<a href="{{ route('admin.work.create', ['tasks', 'project_id' => $record->id]) }}" class="btn btn-ghost">Add task to this project</a>@endif</div>
</form>
@endsection
