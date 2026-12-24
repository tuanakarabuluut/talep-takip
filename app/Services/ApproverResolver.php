<?php

namespace App\Services;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Delegation;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "Bu talebe şu an kim karar verebilir?" sorusunu üç biçimde yanıtlar:
 * tek talep için (principalFor), liste için SQL olarak (scopeAwaiting), bildirim için kişi listesi (deciders).
 * Üçünün aynı sonucu verdiğini ApprovalEngineTest denetler.
 */
class ApproverResolver
{
    /**
     * Kullanıcının hangi kimlikle karar verdiğini döndürür: kendisi ya da vekili olduğu kişi.
     * Yetkisi yoksa null döner.
     */
    public function principalFor(User $user, WorkRequest $request): ?User
    {
        if ($request->user_id === $user->id || $request->status !== RequestStatus::Pending) {
            return null;
        }

        // Sistem yöneticisi, onaycısı ulaşılamayan bir adımda da karar verebilir.
        if ($user->isAdmin()) {
            return $user;
        }

        $step = $request->activeStep;

        return $step === null ? null : $this->identities($user)->first(fn (User $person) => $person->id !== $request->user_id
            && match ($step->approver) {
                ApproverType::Manager => $person->isManager() && $person->department_id === $request->department_id,
                ApproverType::Admin => $person->isAdmin(),
                ApproverType::User => $person->id === $step->user_id,
            });
    }

    /** principalFor ile aynı kural, veritabanı sorgusu olarak. */
    public function scopeAwaiting(Builder $query, User $user): void
    {
        $query->where('work_requests.user_id', '!=', $user->id)
            ->where('work_requests.status', RequestStatus::Pending);

        if ($user->isAdmin()) {
            return;
        }

        $people = $this->identities($user);

        $query->whereHas('activeStep', fn (Builder $step) => $step->where(function (Builder $any) use ($people) {
            foreach ($people as $person) {
                $any->orWhere(fn (Builder $q) => $q
                    ->where('work_requests.user_id', '!=', $person->id)
                    ->where(function (Builder $q) use ($person) {
                        $q->where(fn (Builder $q) => $q
                            ->where('request_steps.approver', ApproverType::User)
                            ->where('request_steps.user_id', $person->id));

                        if ($person->isManager()) {
                            $q->orWhere(fn (Builder $q) => $q
                                ->where('request_steps.approver', ApproverType::Manager)
                                ->where('work_requests.department_id', $person->department_id));
                        }

                        if ($person->isAdmin()) {
                            $q->orWhere('request_steps.approver', ApproverType::Admin);
                        }
                    }));
            }
        }));
    }

    /** Aktif adımın asıl onaycıları ve bugünkü vekilleri. @return Collection<int, User> */
    public function deciders(WorkRequest $request): Collection
    {
        $step = $request->activeStep;

        if ($step === null) {
            return collect();
        }

        $owners = User::query()
            ->where('is_active', true)
            ->whereKeyNot($request->user_id)
            ->where(fn (Builder $q) => match ($step->approver) {
                ApproverType::Manager => $q->where('role', Role::Manager)->where('department_id', $request->department_id),
                ApproverType::Admin => $q->where('role', Role::Admin),
                ApproverType::User => $q->whereKey($step->user_id),
            })
            ->get();

        $delegates = User::query()
            ->where('is_active', true)
            ->whereKeyNot($request->user_id)
            ->whereIn('id', Delegation::query()->today()->whereIn('user_id', $owners->modelKeys())->select('delegate_id'))
            ->get();

        $people = $owners->merge($delegates)->unique('id')->values();

        // Onaycı kalmadıysa talep ortada kalmasın
        return $people->isNotEmpty() ? $people : $this->admins()->where('id', '!=', $request->user_id)->values();
    }

    /** @return Collection<int, User> */
    public function managersOf(WorkRequest $request): Collection
    {
        return User::query()->where('role', Role::Manager)->where('is_active', true)
            ->where('department_id', $request->department_id)->whereKeyNot($request->user_id)->get();
    }

    /** @return Collection<int, User> */
    public function admins(): Collection
    {
        return User::query()->where('role', Role::Admin)->where('is_active', true)->get();
    }

    /** Kişinin kendisi ve bugün vekili olduğu kişiler. @return Collection<int, User> */
    private function identities(User $user): Collection
    {
        $represented = User::query()
            ->where('is_active', true)
            ->whereIn('id', Delegation::query()->today()->where('delegate_id', $user->id)->select('user_id'))
            ->get();

        return collect([$user])->concat($represented);
    }
}
