<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::with('department')->orderByDesc('is_active')->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return $this->form(new User([
            'role' => Role::Employee,
            'is_active' => true,
            'annual_leave_days' => config('requests.default_leave_days'),
            'name' => '', 'email' => '', 'department_id' => null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = User::create($this->validated($request));

        return redirect()->route('users.index')->with('status', "{$user->name} eklendi.");
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // Yönetici yanlışlıkla kendini sistemin dışında bırakmasın.
        if ($user->is($request->user()) && (! $data['is_active'] || $data['role'] !== Role::Admin->value)) {
            throw ValidationException::withMessages(['role' => 'Kendi yöneticilik yetkini kaldıramaz ve hesabını kapatamazsın.']);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('status', "{$user->name} güncellendi.");
    }

    private function form(User $user): View
    {
        return view('users.form', ['user' => $user, 'departments' => Department::orderBy('name')->get()]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'role' => ['required', Rule::enum(Role::class)],
            'annual_leave_days' => ['required', 'integer', 'between:0,60'],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        // Düzenlerken boş bırakılan şifre değişmez.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        return $data;
    }
}
