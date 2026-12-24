<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\User;
use Carbon\CarbonInterface;

class LeaveService
{
    /** Onaylanan ve onay bekleyen izinler düşüldükten sonra kalan gün. */
    public function remainingDays(User $user, int $year): int
    {
        $used = $user->workRequests()
            ->where('type', RequestType::Leave)
            ->whereIn('status', RequestStatus::countsAgainstLeave())
            ->whereYear('start_date', $year)
            ->sum('leave_days');

        return $user->annual_leave_days - (int) $used;
    }

    public function overlaps(User $user, CarbonInterface $start, CarbonInterface $end): bool
    {
        return $user->workRequests()
            ->where('type', RequestType::Leave)
            ->whereIn('status', RequestStatus::countsAgainstLeave())
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->exists();
    }
}
