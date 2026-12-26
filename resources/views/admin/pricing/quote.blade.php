@extends('admin.layouts.app')
@section('title', 'Quote Builder')
@section('content')
@php $q = $quote; @endphp
<form method="POST" action="{{ route('admin.quote.update') }}">
    @csrf @method('PUT')
    <div class="page-actions">
        <p>The "Your exact price in 2 minutes" section on the homepage. Visitors pick what they need and send you the list. An item with no price shows "Priced in your quote", and a total appears only when everything picked has a price.</p>
        <label class="toggle"><input type="checkbox" name="enabled" value="1" @checked($q['enabled'])><i></i> Show on homepage</label>
    </div>
    <div class="card" style="margin-bottom:20px"><div class="card-body">
        <div class="form-group"><label class="form-label" for="intro">Text under the heading</label><textarea class="form-control" id="intro" name="intro" rows="2" maxlength="300" required style="min-height:80px">{{ old('intro', $q['intro']) }}</textarea><div class="form-hint">The heading itself is under Section Headings.</div></div>
        <div class="form-grid-3">
            <div class="form-group"><label class="form-label">Currency</label><select class="form-control" name="currency">@foreach(config('documents.currencies') as $c)<option @selected($c === $q['currency'])>{{ $c }}</option>@endforeach</select></div>
            <div class="form-group"><label class="form-label">Price per page</label><input class="form-control" type="number" step="any" min="0" name="page_price" value="{{ $q['page_price'] }}" placeholder="Priced in quote"></div>
            <div class="form-group"><label class="form-label">Pages selected at first</label><input class="form-control" type="number" min="1" max="200" name="pages" value="{{ $q['pages'] }}" required></div>
        </div>
    </div></div>
    <div class="cols">
        @foreach(['types' => ['What are you building?', 'Business website'], 'levels' => ['Design level', 'Standard'], 'options' => ['Features', 'Online booking']] as $field => [$title, $example])
        <div class="card" data-repeat>
            <div class="card-head"><div class="card-title">{{ $title }}</div><button type="button" class="btn btn-ghost btn-sm" data-add><x-icon name="plus" :size="15"/> Add</button></div>
            <div class="card-body" data-rows>@foreach($q[$field] as $i => $row)@include('admin.pricing.quote-row')@endforeach</div>
            <template>@include('admin.pricing.quote-row', ['i' => '__i__', 'row' => ['name' => '', 'price' => null]])</template>
        </div>
        @endforeach
    </div>
    <div style="margin-top:20px"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Publish quote builder</button></div>
</form>
@endsection
