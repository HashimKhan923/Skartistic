@extends('admin.finance.layout')
@php $e = $engagement; $v = fn ($k) => old($k, $e->$k instanceof \Carbon\Carbon ? $e->$k->toDateString() : $e->$k); @endphp
@section('title', $e->exists ? 'Edit '.$e->title : 'Add outsourced work')
@section('content')
<form method="POST" action="{{ $e->exists ? route('admin.engagements.update', $e) : route('admin.engagements.store') }}" class="card" style="max-width:920px">@csrf @if($e->exists) @method('PUT') @endif
    <div class="card-body form-grid" style="row-gap:0">
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="title">Work <span class="req">*</span></label><input class="form-control" id="title" name="title" value="{{ $v('title') }}" required maxlength="255" placeholder="Illustrations for the home page"></div>
        @include('admin.desk.links', ['record' => $e, 'show' => ['vendor'], 'projectRequired' => true, 'projectLabel' => 'Client project', 'vendorRequired' => true, 'vendorLabel' => 'Done by'])
        @if($sensitive)<div class="form-group"><label class="form-label" for="agreed_cost">Agreed cost</label><input class="form-control" id="agreed_cost" type="number" step="0.01" min="0" name="agreed_cost" value="{{ (float) $v('agreed_cost') ? $v('agreed_cost') : '' }}" inputmode="decimal"><div class="form-hint">The full amount. Advances and part payments are recorded against it.</div></div>
        <div class="form-group"><label class="form-label" for="currency">Currency</label><select class="form-control" id="currency" name="currency">@foreach(config('documents.currencies') as $x)<option @selected($v('currency') === $x)>{{ $x }}</option>@endforeach</select></div>@endif
        <div class="form-group"><label class="form-label" for="start_date">Starts <span class="req">*</span></label><input class="form-control" id="start_date" type="date" name="start_date" value="{{ $v('start_date') }}" required></div>
        <div class="form-group"><label class="form-label" for="deadline">Deadline</label><input class="form-control" id="deadline" type="date" name="deadline" value="{{ $v('deadline') }}"></div>
        @if($sensitive)<div class="form-group"><label class="form-label" for="pay_by">Pay in full before</label><input class="form-control" id="pay_by" type="date" name="pay_by" value="{{ $v('pay_by') }}"><div class="form-hint">Empty means the deadline.</div></div>@endif
        <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="scope">Scope</label><textarea class="form-control" id="scope" name="scope" rows="4">{{ $v('scope') }}</textarea></div>
        @if(! $e->exists)<div class="form-group" style="grid-column:1/-1"><label class="form-label" for="deliverables">Deliverables</label><textarea class="form-control" id="deliverables" name="deliverables" rows="3" style="min-height:90px" placeholder="One on each line">{{ old('deliverables') }}</textarea></div>@endif
    </div><div class="card-footer row"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save</button><a class="btn btn-ghost" href="{{ $e->exists ? $e->activityUrl() : route('admin.engagements.index') }}">Cancel</a></div></form>
@endsection
