<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\User;
use App\Models\WorkRequest;
use App\Services\ApproverResolver;

/** "Kim neyi yapabilir?" sorusunun cevabı bu sınıftadır. */
class WorkRequestPolicy
{
    public function __construct(private ApproverResolver $approvers) {}

    public function view(User $user, WorkRequest $request): bool
    {
        return $user->isAdmin()
            || $request->user_id === $user->id
            || ($user->isManager() && $request->department_id === $user->department_id)
            || $this->decide($user, $request)
            // Karar vermiş olan kişi talebi sonradan da görebilir
            || $request->events()->where('user_id', $user->id)->exists();
    }

    /** Sistem yöneticisi son onay makamı olduğu için kendisi talep açmaz. */
    public function create(User $user): bool
    {
        return ! $user->isAdmin();
    }

    public function decide(User $user, WorkRequest $request): bool
    {
        return $this->approvers->principalFor($user, $request) !== null;
    }

    public function cancel(User $user, WorkRequest $request): bool
    {
        if ($request->user_id !== $user->id) {
            return false;
        }

        // Onaylanmış izin, başlamadığı sürece geri çekilebilir.
        return $request->status === RequestStatus::Pending
            || ($request->status === RequestStatus::Approved
                && $request->type === RequestType::Leave
                && $request->start_date->isFuture());
    }

    /** İzin onaylanınca iş biter. Malzeme ve IT taleplerinin ayrıca yerine getirilmesi gerekir. */
    public function complete(User $user, WorkRequest $request): bool
    {
        return $user->isAdmin()
            && $request->status === RequestStatus::Approved
            && $request->type !== RequestType::Leave;
    }
}
