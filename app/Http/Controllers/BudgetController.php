<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Department;
use App\Services\BudgetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BudgetController extends Controller
{
    public function index(Request $request, BudgetService $budgets): View
    {
        $month = $request->validate(['ay' => ['nullable', 'date_format:Y-m']])['ay'] ?? now()->format('Y-m');
        $user = $request->user();

        return view('budgets.index', [
            'month' => $month,
            'rows' => $budgets->overview($month, $user->isAdmin() ? null : $user->department_id),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ay' => ['required', 'date_format:Y-m'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'between:0,999999999', 'decimal:0,2'],
        ]);

        DB::transaction(function () use ($data) {
            foreach (Department::pluck('id') as $id) {
                $amount = $data['amounts'][$id] ?? null;
                $key = ['department_id' => $id, 'month' => $data['ay']];

                // Boş bırakılan departmanda bütçe sınırı uygulanmaz.
                $amount === null
                    ? Budget::where($key)->delete()
                    : Budget::updateOrCreate($key, ['amount' => $amount]);
            }
        });

        return redirect()->route('budgets.index', ['ay' => $data['ay']])->with('status', 'Bütçeler kaydedildi.');
    }

    /** Yalnızca bu ay için bütçesi olmayan departmanları doldurur. */
    public function copyPrevious(Request $request): RedirectResponse
    {
        $month = $request->validate(['ay' => ['required', 'date_format:Y-m']])['ay'];
        $previous = Carbon::createFromFormat('!Y-m', $month)->subMonth()->format('Y-m');
        $source = Budget::where('month', $previous)->get();

        foreach ($source as $budget) {
            Budget::firstOrCreate(['department_id' => $budget->department_id, 'month' => $month], ['amount' => $budget->amount]);
        }

        return redirect()->route('budgets.index', ['ay' => $month])
            ->with('status', $source->isEmpty() ? 'Önceki ayda kayıtlı bütçe yok.' : 'Önceki ayın bütçeleri kopyalandı.');
    }
}
