<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Access;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('admin.profile', ['user' => auth()->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'             => 'required|string|max:120',
            'email'            => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'avatar'           => 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120',
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password'         => ['nullable', 'string', 'confirmed', AuthController::rule()],
        ]);

        // The email is the login, so changing it needs the password as well
        if ($data['email'] !== $user->email && ! $request->filled('current_password')) {
            return back()->withInput()->withErrors(['current_password' => 'Enter your current password to change your email.']);
        }

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        if ($request->boolean('remove_avatar') || $request->hasFile('avatar')) {
            Uploads::delete($user->avatar);
            $user->avatar = $request->hasFile('avatar') ? Uploads::store($request->file('avatar'), 'avatars', 'avatar') : null;
        }
        $user->save();
        if (! empty($data['password'])) {
            Access::endSessions($user, $request->session()->getId());
        }

        return back()->with('success', 'Profile saved.');
    }
}
