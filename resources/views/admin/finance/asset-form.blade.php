@extends('admin.finance.layout')
@section('title', 'Add asset')
@section('content')
<form method="POST" action="{{ route('admin.finance.assets.store') }}" class="card" style="max-width:920px">@csrf<div class="card-body form-grid" style="row-gap:0">
    <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="as-how">How did it enter the company?</label><select class="form-control" id="as-how" name="how"><option value="purchase" @selected(old('how') !== 'owned')>Bought: also add it to what the company has to pay</option><option value="owned" @selected(old('how') === 'owned')>Already owned before the ledger started: only record its value</option></select></div>
    @include('admin.finance.asset-details')
    <div class="form-group"><label class="form-label" for="as-price">Price <span class="req">*</span></label><input class="form-control" id="as-price" type="number" step="0.01" min="0.01" name="price" value="{{ old('price') }}" required></div>
    <div class="form-group"><label class="form-label" for="as-cur">Currency</label><select class="form-control" id="as-cur" name="currency">@foreach(config('documents.currencies') as $c)<option @selected(old('currency', 'PKR') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label class="form-label" for="as-date">Bought on <span class="req">*</span></label><input class="form-control" id="as-date" type="date" name="purchased_on" value="{{ old('purchased_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
    <div class="form-group" data-when="how=purchase"><label class="form-label" for="as-vendor">Bought from</label><select class="form-control" id="as-vendor" name="vendor_id"><option value="">No vendor</option>@foreach($vendors as $v)<option value="{{ $v->id }}" @selected((string) old('vendor_id') === (string) $v->id)>{{ $v->name }}</option>@endforeach</select></div>
    <div class="form-group"><label class="form-label" for="as-life">Useful life in months</label><input class="form-control" id="as-life" type="number" min="1" max="600" name="life_months" value="{{ old('life_months') }}"><div class="form-hint">The price is spread as a cost over these months. Leave empty for no depreciation.</div></div>
    <div class="form-group"><label class="form-label" for="as-sal">Value at the end</label><input class="form-control" id="as-sal" type="number" step="0.01" min="0" name="salvage" value="{{ old('salvage') }}"></div>
    <div class="form-group" style="grid-column:1/-1"><label class="form-label" for="as-notes">Notes</label><textarea class="form-control" id="as-notes" name="notes" rows="2" style="min-height:74px">{{ old('notes') }}</textarea></div>
</div><div class="card-footer row"><button class="btn btn-primary">Add asset</button><a class="btn btn-ghost" href="{{ route('admin.finance.assets.index') }}">Cancel</a></div></form>
@endsection
