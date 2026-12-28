<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit;
use App\Support\Presences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    /** Too well known to protect anything; signing in with one leads straight to choosing a new password. */
    private const WEAK = ['password', 'password1', '12345678', '123456789', '1234567890', 'admin123', 'admin1234', 'qwerty123'];

    public static function rule(): PasswordRule
    {
        return PasswordRule::min(10)->letters()->numbers();
    }

    public function showLogin()
    {
        return Auth::check() ? redirect()->route('admin.dashboard') : view('admin.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|string|email|max:255', 'password' => 'required|string']);
        $user = Auth::getProvider()->retrieveByCredentials($credentials);

        if (! $user || ! Auth::getProvider()->validateCredentials($user, $credentials)) {
            Audit::record('login_failed', $user, $credentials['email']);

            return back()->withInput($request->only('email'))->withErrors(['email' => 'Invalid credentials.']);
        }
        if (! $user->isActive()) {
            Audit::record('login_blocked', $user);

            return back()->withInput($request->only('email'))->withErrors(['email' => 'This account has no active access. Ask an administrator.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()] + (in_array(strtolower($credentials['password']), self::WEAK) ? ['must_change_password' => true] : []))->saveQuietly();
        Audit::record('login', $user);
        Presences::touch($request, true);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Audit::record('logout', Auth::user());
        Presences::end(Presences::key($request->session()->getId()));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /* ── A new password: required after signing in, or through a one-time link ── */

    public function showChange()
    {
        return view('admin.auth.password', ['action' => route('admin.password.update'), 'link' => false]);
    }

    public function change(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', self::rule()]]);
        $this->setPassword($request->user(), $data['password'], $request->session()->getId());

        return redirect()->route('admin.dashboard')->with('success', 'New password saved. Other devices were signed out.');
    }

    public function showSetup(Request $request, string $token)
    {
        return view('admin.auth.password', ['action' => route('admin.setup.store', $token), 'link' => true, 'email' => (string) $request->query('email', '')]);
    }

    public function setup(Request $request, string $token)
    {
        $data = $request->validate(['email' => 'required|string|email', 'password' => ['required', 'confirmed', self::rule()]]);
        $status = Password::reset($data + ['token' => $token, 'password_confirmation' => $data['password']], fn (User $user, string $password) => $this->setPassword($user, $password));

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('status', 'Password saved. You can sign in now.')
            : back()->withInput($request->only('email'))->withErrors(['email' => 'This link is not valid any more. Ask an administrator for a new one.']);
    }

    private function setPassword(User $user, string $password, ?string $keepSession = null): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->saveQuietly();
        Access::endSessions($user, $keepSession);
        Audit::record('password_changed', $user);
    }
}
