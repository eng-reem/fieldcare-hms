<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SessionController extends Controller
{
    public function store(LoginRequest $request)
    {
        Auth::login($request->authenticate(), $request->boolean('remember'));
        $request->session()->regenerate();
        AuditLog::record('login', $request->user());

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request)
    {
        AuditLog::record('logout', $request->user());
        $locale = app()->getLocale();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $locale);

        return redirect()->route('login');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ]);
        $user = $request->user();
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        AuditLog::record('password_changed', $user);
        $request->session()->regenerate();
        // Other devices are signed out; this one stays.
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return redirect()->route('dashboard')->with('success', __('ui.password_changed'));
    }

    public function locale(Request $request)
    {
        $data = $request->validate(['locale' => ['required', Rule::in(['en', 'ar'])]]);
        $request->session()->put('locale', $data['locale']);
        $request->user()?->update($data);

        return back();
    }
}
