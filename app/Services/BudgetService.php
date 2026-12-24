<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Budget;
use App\Models\Department;
use App\Models\WorkRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Departmanların aylık malzeme bütçesi. Harcama, talebin kesin onaylandığı aya yazılır. */
class BudgetService
{
    /** Bir ay için bütün departmanların bütçe, harcama ve bekleyen tutarı */
    public function overview(string $month, ?int $departmentId = null): Collection
    {
        $budgets = Budget::where('month', $month)->pluck('amount', 'department_id');
        $spent = $this->spent($month)->groupBy('department_id')
            ->selectRaw('department_id, SUM(amount) AS total')->pluck('total', 'department_id');
        // Bekleyenler henüz bir aya yazılmadığı için yalnızca bu ayda anlamlıdır.
        $pending = $month === now()->format('Y-m')
            ? WorkRequest::query()->where('type', RequestType::Material)->where('status', RequestStatus::Pending)
                ->groupBy('department_id')->selectRaw('department_id, SUM(amount) AS total')->pluck('total', 'department_id')
            : collect();

        return Department::query()
            ->when($departmentId, fn (Builder $q) => $q->whereKey($departmentId))
            ->orderBy('name')->get()
            ->map(fn (Department $department) => (object) [
                'id' => $department->id,
                'name' => $department->name,
                'limit' => isset($budgets[$department->id]) ? (float) $budgets[$department->id] : null,
                'spent' => (float) ($spent[$department->id] ?? 0),
                'pending' => (float) ($pending[$department->id] ?? 0),
            ]);
    }

    /**
     * Talep bugün onaylanırsa bütçe ne olur? Bütçe tanımlı değilse null döner.
     *
     * @return object{limit: float, spent: float, after: float, exceeds: bool}|null
     */
    public function impact(WorkRequest $request, bool $lock = false): ?object
    {
        if ($request->type !== RequestType::Material) {
            return null;
        }

        $month = now()->format('Y-m');
        // Aynı departmandan iki talep aynı anda onaylanırsa ikisi de eski toplamı görmesin diye kilitlenir.
        $budget = Budget::where('department_id', $request->department_id)->where('month', $month)
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())->first();

        if ($budget === null) {
            return null;
        }

        $limit = (float) $budget->amount;
        $spent = (float) $this->spent($month)->where('department_id', $request->department_id)
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())->sum('amount');
        $after = round($spent + (float) $request->amount, 2);

        return (object) ['limit' => $limit, 'spent' => $spent, 'after' => $after, 'exceeds' => $after > $limit];
    }

    private function spent(string $month): Builder
    {
        $start = Carbon::createFromFormat('!Y-m', $month);

        return WorkRequest::query()
            ->where('type', RequestType::Material)
            ->whereIn('status', [RequestStatus::Approved, RequestStatus::Completed])
            ->whereBetween('decided_at', [$start, $start->copy()->endOfMonth()]);
    }
}
