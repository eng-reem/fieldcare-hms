<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['users' => User::with('roles', 'facility')->orderByDesc('is_active')->orderBy('name')->paginate(20)]);
    }

    public function create()
    {
        return $this->form(new User(['is_active' => true]));
    }

    public function edit(User $user)
    {
        return $this->form($user);
    }

    public function store(Request $request)
    {
        return $this->save($request, new User, 'ui.user_created');
    }

    public function update(Request $request, User $user)
    {
        return $this->save($request, $user, 'ui.user_updated');
    }

    private function form(User $user)
    {
        return view('users.form', ['user' => $user, 'facilities' => Facility::where('is_active', true)->get()]);
    }

    private function save(Request $request, User $user, string $message)
    {
        $roles = config('fieldcare.roles');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_keys($roles))],
            'facility_id' => ['nullable', Rule::exists('facilities', 'id')],
            'is_active' => ['required', 'boolean'],
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $orgWide = in_array('facilities.all', $roles[$data['role']], true);
        if (! $orgWide && empty($data['facility_id'])) {
            throw ValidationException::withMessages(['facility_id' => __('ui.facility_required')]);
        }
        $before = $user->exists ? $user->getRoleNames()->first() : null;
        if ($user->is($request->user()) && ($data['role'] !== $before || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => __('ui.own_account')]);
        }

        DB::transaction(function () use ($user, $data, $orgWide, $before, $request) {
            $existed = $user->exists;
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'facility_id' => $orgWide ? null : $data['facility_id'], 'is_active' => $data['is_active']]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->remember_token = Str::random(60);
            }
            $user->save();
            if ($before !== $data['role']) {
                $user->syncRoles($data['role']);
                AuditLog::record('role_changed', $user, ['old_values' => ['role' => $before], 'new_values' => ['role' => $data['role']]]);
            }
            if ($existed && ! empty($data['password'])) {
                AuditLog::record('password_reset', $user);
                // Sign the person out everywhere; the administrator's own current session stays.
                DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            }
        });

        return redirect()->route('users')->with('success', __($message, ['name' => $user->name]));
    }
}
