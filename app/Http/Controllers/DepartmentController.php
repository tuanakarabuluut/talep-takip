<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\WorkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('settings.departments', [
            'departments' => Department::withCount('users')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return back()->with('status', 'Departman eklendi.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));

        return back()->with('status', 'Departmanın adı değiştirildi.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        // Geçmiş raporlar bozulmasın diye kullanılmış departman silinmez.
        if ($department->users()->exists() || WorkRequest::where('department_id', $department->id)->exists()) {
            return back()->withErrors(['name' => "{$department->name} silinemez, çünkü çalışanı veya geçmiş talebi var."]);
        }

        $department->delete();

        return back()->with('status', 'Departman silindi.');
    }

    /** @return array{name: string} */
    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate(
            ['name' => ['required', 'string', 'max:100', Rule::unique('departments')->ignore($department)]],
            attributes: ['name' => 'departman adı'],
        );
    }
}
