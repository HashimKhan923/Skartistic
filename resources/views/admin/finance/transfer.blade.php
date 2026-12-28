@extends('admin.finance.layout')
@section('title', 'Transfer')
@section('content')
<p class="fin-note">Moving money between your own accounts. It is not counted as income or a cost.</p>
<form method="POST" action="{{ route('admin.finance.transfer.store') }}" class="card" style="max-width:860px">@csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Str::uuid()) }}">
    <div class="card-body form-grid" style="row-gap:0">
        @foreach(['from' => 'From', 'to' => 'To'] as $k => $l)<div class="form-group"><label class="form-label" for="t-{{ $k }}">{{ $l }} <span class="req">*</span></label><select class="form-control" id="t-{{ $k }}" name="{{ $k }}" required><option value="">Choose an account</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string) old($k) === (string) $a->id)>{{ $a->name }} ({{ $a->currency }})</option>@endforeach</select></div>@endforeach
        <div class="form-group"><label class="form-label" for="t-amount">Amount sent <span class="req">*</span></label><input class="form-control" id="t-amount" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required inputmode="decimal"></div>
        <div class="form-group"><label class="form-label" for="t-arrives">Amount that arrives</label><input class="form-control" id="t-arrives" type="number" step="0.01" min="0" name="arrives" value="{{ old('arrives') }}" inputmode="decimal"><div class="form-hint">Only when the two accounts use different currencies.</div></div>
        <div class="form-group"><label class="form-label" for="t-fee">Bank fee</label><input class="form-control" id="t-fee" type="number" step="0.01" min="0" name="fee" value="{{ old('fee') }}" inputmode="decimal"><div class="form-hint">Taken from the first account and booked as a bank charge.</div></div>
        <div class="form-group"><label class="form-label" for="t-date">Date <span class="req">*</span></label><input class="form-control" id="t-date" type="date" name="date" value="{{ old('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="form-group"><label class="form-label" for="t-ref">Reference</label><input class="form-control" id="t-ref" name="reference" value="{{ old('reference') }}" maxlength="120"></div>
        <div class="form-group"><label class="form-label" for="t-notes">Notes</label><input class="form-control" id="t-notes" name="notes" value="{{ old('notes') }}" maxlength="2000"></div>
    </div><div class="card-footer row"><button class="btn btn-primary">Record transfer</button><a class="btn btn-ghost" href="{{ route('admin.finance.accounts.index') }}">Cancel</a></div></form>
@endsection
