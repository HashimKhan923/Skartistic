@extends('admin.layouts.app')
@section('title', 'Add person')
@section('content')
<form method="POST" action="{{ route('admin.access.users.store') }}" class="card" style="max-width:860px">@csrf
    <div class="card-body form-grid" style="row-gap:0">
        @include('admin.access.fields', ['person' => null])
        <div class="form-group"><label class="form-label" for="role">Role <span class="req">*</span></label><select class="form-control" id="role" name="role_id" required><option value="">Choose a role</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected((string) old('role_id') === (string) $r->id)>{{ $r->name }}{{ $r->description ? ': '.$r->description : '' }}</option>@endforeach</select></div>
        <p class="form-hint" style="grid-column:1/-1">After saving you get a one-time link to send them, so they choose their own password.</p>
    </div>
    <div class="card-footer row"><button class="btn btn-primary">Add person</button><a class="btn btn-ghost" href="{{ route('admin.access.users.index') }}">Cancel</a></div>
</form>
@endsection
