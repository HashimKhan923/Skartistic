@extends('admin.layouts.app')
@section('title', 'My Profile')
@section('content')
<form method="POST" action="{{ route('admin.profile.update') }}" enctype="multipart/form-data" class="card" style="max-width:760px">
    @csrf @method('PUT')
    <div class="card-body">
        <div class="row" style="gap:20px;margin-bottom:26px">
            <span class="user-avatar" id="av" style="width:92px;height:92px;border-radius:26px;font-size:34px">@if($user->avatar)<img src="{{ asset('storage/'.$user->avatar) }}" alt="">@else{{ strtoupper(substr($user->name, 0, 1)) }}@endif</span>
            <div class="grow"><label class="form-label" for="avatar">Profile picture</label><input class="form-control" type="file" id="avatar" name="avatar" accept=".png,.jpg,.jpeg,.webp">
                @if($user->avatar)<label class="form-check" style="margin-top:8px"><input type="checkbox" name="remove_avatar" value="1"> <span>Remove picture</span></label>@endif</div>
        </div>
        <div class="form-grid">
            <div class="form-group"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ old('name', $user->name) }}" required><div class="form-hint">Used in the dashboard greeting.</div></div>
            <div class="form-group"><label class="form-label" for="email">Login email</label><input class="form-control" id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required></div>
        </div>
        <div class="form-section" style="margin-bottom:0"><div class="form-section-title"><x-icon name="lock" :size="17"/> Change password</div>
            <div class="form-group"><label class="form-label" for="cp">Current password</label><input class="form-control" id="cp" type="password" name="current_password" autocomplete="current-password"><div class="form-hint">Needed only to change your email or password.</div></div>
            <div class="form-grid"><div class="form-group" style="margin:0"><label class="form-label" for="np">New password</label><input class="form-control" id="np" type="password" name="password" minlength="10" autocomplete="new-password"><div class="form-hint">At least 10 characters, with letters and numbers.</div></div>
            <div class="form-group" style="margin:0"><label class="form-label" for="np2">Repeat new password</label><input class="form-control" id="np2" type="password" name="password_confirmation" autocomplete="new-password"></div></div></div>
    </div>
    <div class="card-footer"><button class="btn btn-primary"><x-icon name="save" :size="16"/> Save profile</button></div>
</form>
<p class="form-hint" style="max-width:760px;margin-top:16px;line-height:1.6">Activity inside this dashboard is recorded: when you sign in, which section is open, your browser and device, and the changes you make. Authorised managers can see it. Nothing outside this dashboard is monitored.</p>
@endsection
@section('scripts')<script>document.getElementById('avatar').onchange=function(){if(this.files[0]){var i=new Image();i.src=URL.createObjectURL(this.files[0]);document.getElementById('av').replaceChildren(i)}}</script>@endsection
