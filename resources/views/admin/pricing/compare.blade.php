@extends('admin.layouts.app')
@section('title', 'Compare Plans')
@section('content')
<div class="page-actions">
    <p>The table on the Pricing page. {{ $custom ? 'You are using your own version.' : 'Right now it is worked out from the feature list of each plan. Save here to take over and edit it freely.' }} Type <b>yes</b> for a tick, <b>no</b> for a dash, or any short text.</p>
    <div class="row">
        @if($custom)<form method="POST" action="{{ route('admin.compare.reset') }}" data-confirm="Discard your table and build it from the plan features again?">@csrf @method('DELETE')<button class="btn btn-ghost">Build from plans</button></form>@endif
        <a href="{{ route('pricing') }}#compare" target="_blank" rel="noopener" class="btn btn-ghost">View on site</a>
    </div>
</div>
@if($plans->isEmpty())
<div class="card"><div class="empty"><x-icon name="columns" :size="34"/><b>No published plans</b>Add a pricing plan first.<br><a class="btn btn-primary" href="{{ route('admin.pricing.create') }}">Add plan</a></div></div>
@else
<form method="POST" action="{{ route('admin.compare.update') }}" class="card" data-repeat>
    @csrf @method('PUT')
    <div class="table-wrap">
        <table class="cmp-edit" style="--n:{{ $plans->count() }}">
            <thead><tr><th>Feature</th>@foreach($plans as $plan)<th>{{ $plan->name }}</th>@endforeach<th>Highlight</th><th></th></tr></thead>
            <tbody data-rows>@foreach($rows as $i => $row)@include('admin.pricing.compare-row', ['i' => $i, 'row' => $row])@endforeach</tbody>
        </table>
    </div>
    <template>@include('admin.pricing.compare-row', ['i' => '__i__', 'row' => ['label' => '', 'highlight' => false, 'values' => []]])</template>
    <div class="card-footer row between"><button type="button" class="btn btn-ghost" data-add><x-icon name="plus" :size="16"/> Add feature</button><button class="btn btn-primary"><x-icon name="save" :size="16"/> Publish table</button></div>
</form>
@endif
@endsection
