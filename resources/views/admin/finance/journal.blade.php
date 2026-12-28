@extends('admin.finance.layout')
@section('title', 'Manual entry')
@section('content')
@php $rows = old('lines', [['account_id' => ''], ['account_id' => '']]); @endphp
<p class="fin-note">For money without an invoice or expense, such as other income, an owner deposit or a correction. Example: money put in by the owner is a debit on the bank account and a credit on Owner capital and drawings.</p>
<form method="POST" action="{{ route('admin.finance.journal.store') }}" class="card" data-journal>@csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Str::uuid()) }}">
    <div class="card-body form-grid" style="row-gap:0">
        <div class="form-group"><label class="form-label" for="j-desc">Description <span class="req">*</span></label><input class="form-control" id="j-desc" name="description" value="{{ old('description') }}" required maxlength="255"></div>
        <div class="form-group"><label class="form-label" for="j-type">Type</label><select class="form-control" id="j-type" name="type">@foreach(['income', 'expense', 'tax', 'adjustment', 'other'] as $k)<option value="{{ $k }}" @selected(old('type') === $k)>{{ config('finance.types')[$k] }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="j-date">Date <span class="req">*</span></label><input class="form-control" id="j-date" type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="form-group"><label class="form-label" for="j-cur">Currency</label><select class="form-control" id="j-cur" name="currency">@foreach(config('documents.currencies') as $c)<option @selected(old('currency', 'PKR') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="j-client">Client</label><select class="form-control" id="j-client" name="client_id" data-picker><option value="">None</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected((string) old('client_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="j-project">Project</label><select class="form-control" id="j-project" name="project_id" data-picker><option value="">None</option>@foreach($projects as $c)<option value="{{ $c->id }}" @selected((string) old('project_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="form-group"><label class="form-label" for="j-ref">Reference</label><input class="form-control" id="j-ref" name="reference" value="{{ old('reference') }}" maxlength="120"></div>
        <div class="form-group"><label class="form-label" for="j-notes">Notes</label><input class="form-control" id="j-notes" name="notes" value="{{ old('notes') }}" maxlength="2000"></div>
    </div>
    <div class="card-body" data-repeat style="border-top:1px solid var(--a-line)"><div class="form-section-title">Lines</div>
        <div data-rows>@foreach($rows as $i => $l)@include('admin.finance.journal-line')@endforeach</div>
        <template>@include('admin.finance.journal-line', ['i' => '__i__', 'l' => []])</template>
        <button type="button" class="btn btn-ghost btn-sm" data-add><x-icon name="plus" :size="15"/> Add line</button></div>
    <div class="card-footer row between"><div class="sums"><span>Debit <b data-d></b></span><span>Credit <b data-c></b></span><b data-gap></b></div><button class="btn btn-primary">Post entry</button></div></form>
@endsection
