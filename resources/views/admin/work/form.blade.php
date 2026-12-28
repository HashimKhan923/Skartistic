@extends('admin.layouts.app')
@section('title', $record->exists ? $record->{$meta['name']} : 'Add '.strtolower($meta['one']))
@section('content')
@php
    $m = $meta['key'];
    $fields = [
        'clients' => [['name', 'Name', 'text', true], ['company', 'Company'], ['email', 'Email', 'email'], ['phone', 'Phone', 'tel'], ['address', 'Address', 'area'], ['notes', 'Private notes', 'area']],
        'projects' => [['name', 'Project name', 'text', true], ['client_id', 'Client', $clients->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->company ? ' ('.$c->company.')' : '')])->all()], ['status', 'Status', \App\Models\Project::STATUSES], ['start_date', 'Start date', 'date'], ['deadline', 'Deadline', 'date'], ['contract_value', 'Contract value', 'number'], ['contract_currency', 'Contract currency', array_combine(config('documents.currencies'), config('documents.currencies'))], ['description', 'Description', 'area']],
        'tasks' => [['title', 'Task', 'text', true], ['project_id', 'Project', $projects->pluck('name', 'id')->all()], ['status', 'Status', \App\Models\Task::STATUSES], ['priority', 'Priority', \App\Models\Task::PRIORITIES], ['due_date', 'Due date', 'date'], ['assigned_to', 'Assigned to', $team->mapWithKeys(fn ($u) => [$u->id => $u->name.($u->designation ? ' ('.$u->designation.')' : '')])->when($record->assignee, fn ($c) => $c->put($record->assignee->id, $record->assignee->name))->all()], ['notes', 'Notes', 'area']],
    ][$m];
    $me = auth()->user();
    $hide = array_merge($m === 'clients' && $record->exists && ! $me->allowed('clients.sensitive') ? \App\Models\Client::SENSITIVE : [], $me->allowed('tasks.assign') ? [] : ['assigned_to'], $me->allowed('clients.view') ? [] : ['client_id'], $me->allowed('projects.view') ? [] : ['project_id'], $me->allowed('finance.view') ? [] : ['contract_value', 'contract_currency']);
    $fields = array_filter($fields, fn ($f) => ! in_array($f[0], $hide));
    $defaults = ['status' => $m === 'projects' ? 'active' : 'todo', 'priority' => 'normal', 'contract_currency' => 'PKR'];
@endphp
<div class="{{ $record->exists && $m !== 'tasks' ? 'work-grid' : '' }}">
<form method="POST" action="{{ $record->exists ? route('admin.work.update', [$m, $record->id]) : route('admin.work.store', $m) }}" class="card" style="max-width:860px">
    @csrf @if($record->exists) @method('PUT') @endif
    <div class="card-head"><div class="card-title"><x-icon :name="$meta['icon']"/> {{ $meta['one'] }} details</div><a href="{{ route('admin.work.index', $m) }}" class="btn btn-ghost btn-sm">Back to {{ strtolower($meta['many']) }}</a></div>
    @if(session('duplicate'))<div class="card-body" style="padding-bottom:0"><label class="form-check"><input type="checkbox" name="keep_both" value="1"> <span>This is a different client. Add it anyway.</span></label></div>@endif
    <fieldset class="card-body form-grid plain" style="row-gap:0" @disabled($readonly)>
        @foreach($fields as $f)
        @php [$name, $label, $type, $req] = $f + [2 => 'text', 3 => false]; $value = old($name, $record->$name ?? $defaults[$name] ?? ''); if ($value instanceof \Carbon\Carbon) $value = $value->format('Y-m-d'); @endphp
        <div class="form-group" @if($type === 'area') style="grid-column:1/-1" @endif>
            <label class="form-label" for="f-{{ $name }}">{{ $label }} @if($req)<span class="req">*</span>@endif</label>
            @if(is_array($type))
            <select class="form-control" id="f-{{ $name }}" name="{{ $name }}" @if(str_ends_with($name, '_id') || $name === 'assigned_to') data-picker @if($name === 'client_id' && $me->allowed('clients.create')) data-new="quick-client" @endif @endif>@if(str_ends_with($name, '_id') || $name === 'assigned_to')<option value="">None</option>@endif @foreach($type as $k => $l)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $l }}</option>@endforeach</select>
            @elseif($type === 'area')<textarea class="form-control" id="f-{{ $name }}" name="{{ $name }}" rows="3" style="min-height:90px">{{ $value }}</textarea>
            @else<input class="form-control" id="f-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @if($type === 'number') step="0.01" min="0" inputmode="decimal" @endif @required($req)>@endif
        </div>
        @endforeach
        @if($m === 'projects' && $me->allowed('projects.assign') && $team->count())
        <div class="form-group" style="grid-column:1/-1"><input type="hidden" name="team_shown" value="1"><span class="form-label">Team on this project</span>
            @php $chosen = old('members', $record->exists ? $record->members->pluck('id')->all() : []); @endphp
            <div class="pills">@foreach($team as $u)<label class="pill"><input type="checkbox" name="members[]" value="{{ $u->id }}" @checked(in_array($u->id, $chosen))><span>{{ $u->name }}</span></label>@endforeach</div>
            <div class="form-hint">People whose role shows only assigned projects can open this one once they are on it.</div></div>
        @endif
    </fieldset>
    @if(! $readonly)<div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save {{ strtolower($meta['one']) }}</button><a href="{{ route('admin.work.index', $m) }}" class="btn btn-ghost">Cancel</a>
    </div>@endif
</form>
@if($record->exists && $m !== 'tasks')@include('admin.work.related')@endif
</div>
@if($m === 'projects' && $me->allowed('clients.create'))@include('admin.partials.quick-client')@endif
@endsection
