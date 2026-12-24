<?php

namespace App\Services;

use App\Enums\ApproverType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Enums\StepStatus;
use App\Models\ApprovalRule;
use App\Models\RequestStep;
use App\Models\User;
use App\Models\WorkRequest;
use App\Notifications\RequestUpdate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Onay motoru. Bir talep açıldığında kurallardan adımlar üretir,
 * her kararda sıradaki adıma geçer, adım kalmayınca talebi kapatır.
 */
class ApprovalService
{
    public function __construct(
        private LeaveService $leave,
        private ApproverResolver $approvers,
        private WorkClock $clock,
        private BudgetService $budgets,
    ) {}

    /**
     * @param  array<string, mixed>  $data  doğrulanmış form verisi
     * @param  list<UploadedFile>  $files
     */
    public function submit(User $user, array $data, array $files = []): WorkRequest
    {
        $stored = [];

        try {
            $request = DB::transaction(function () use ($user, $data, $files, &$stored) {
                // Aynı kişi iki sekmeden aynı anda izin isterse bakiye aşılmasın diye satır kilitlenir.
                $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                if ($data['type'] === RequestType::Leave->value) {
                    $data['leave_days'] = $this->checkLeave($user, $data);
                }

                $request = WorkRequest::create([
                    ...$data,
                    'user_id' => $user->id,
                    'department_id' => $user->department_id,
                    'status' => RequestStatus::Pending,
                ]);

                foreach ($files as $file) {
                    $stored[] = $path = $file->store("talepler/{$request->id}");
                    $request->attachments()->create([
                        'name' => $file->getClientOriginalName(), 'path' => $path, 'size' => $file->getSize(),
                    ]);
                }

                $request->steps()->createMany($this->buildSteps($user, $request));
                $this->log($request, $user, 'created');
                $this->activateNext($request);

                return $request;
            });
        } catch (\Throwable $e) {
            // Kayıt geri alındıysa yüklenen dosyalar da silinsin
            Storage::delete($stored);
            throw $e;
        }

        $this->notifyDeciders($request);

        return $request;
    }

    public function approve(WorkRequest $request, User $by, ?string $note = null): WorkRequest
    {
        $request = $this->transition($request, $by, 'decide', function (WorkRequest $request) use ($by, $note) {
            $principal = $this->approvers->principalFor($by, $request);
            $this->addBudgetStepIfNeeded($request, $by);
            $this->closeStep($request, StepStatus::Approved, $by);
            $hasNext = $this->activateNext($request);

            if (! $hasNext) {
                $this->finalize($request, RequestStatus::Approved);
            }

            $this->log($request, $by, $hasNext ? 'forwarded' : 'approved', $note, $principal);
        });

        $request->status === RequestStatus::Pending
            ? $this->notifyDeciders($request)
            : $this->notify(collect([$request->user]), $request, 'approved');

        return $request;
    }

    public function reject(WorkRequest $request, User $by, string $note): WorkRequest
    {
        $request = $this->transition($request, $by, 'decide', function (WorkRequest $request) use ($by, $note) {
            $principal = $this->approvers->principalFor($by, $request);
            $this->closeStep($request, StepStatus::Rejected, $by);
            $this->skipRemaining($request);
            $this->finalize($request, RequestStatus::Rejected);
            $this->log($request, $by, 'rejected', $note, $principal);
        });

        $this->notify(collect([$request->user]), $request, 'rejected');

        return $request;
    }

    public function cancel(WorkRequest $request, User $by): WorkRequest
    {
        $request = $this->transition($request, $by, 'cancel', function (WorkRequest $request) use ($by) {
            $this->skipRemaining($request);
            $request->status = RequestStatus::Cancelled;
            $this->log($request, $by, 'cancelled');
        });

        // Onaylanmış izin geri çekildiyse yöneticinin planı değişir
        if ($request->decided_at !== null) {
            $this->notify($this->approvers->managersOf($request), $request, 'leave_cancelled');
        }

        return $request;
    }

    public function complete(WorkRequest $request, User $by): WorkRequest
    {
        $request = $this->transition($request, $by, 'complete', function (WorkRequest $request) use ($by) {
            $request->status = RequestStatus::Completed;
            $this->log($request, $by, 'completed');
        });

        $this->notify(collect([$request->user]), $request, 'completed');

        return $request;
    }

    /**
     * Süresi dolan adımlar için onaycıyı uyarır. Aynı süre bir kez daha dolarsa sistem yöneticisine iletir.
     *
     * @return array{reminded: int, escalated: int}
     */
    public function chaseOverdue(): array
    {
        $count = ['reminded' => 0, 'escalated' => 0];

        $overdue = RequestStep::query()
            ->with(['workRequest.activeStep', 'workRequest.user'])
            ->where('status', StepStatus::Active)
            ->where('due_at', '<', now())
            ->whereNull('escalated_at');

        foreach ($overdue->lazyById(100) as $step) {
            if ($step->reminded_at === null) {
                $step->update(['reminded_at' => now()]);
                $this->notify($this->approvers->deciders($step->workRequest), $step->workRequest, 'reminder');
                $count['reminded']++;
            } elseif ($step->approver !== ApproverType::Admin
                && $this->clock->addHours($step->due_at, $step->sla_hours)->isPast()) {
                $step->update(['escalated_at' => now()]);
                $this->notify($this->approvers->admins(), $step->workRequest, 'escalated');
                $count['escalated']++;
            }
        }

        return $count;
    }

    /**
     * Kuralları talebe uygular. Uygulanamayan adım (talep sahibinin kendisi, yöneticisi olmayan
     * departman, kapalı hesap) atlanır. Hiç adım kalmazsa karar sistem yöneticisine düşer.
     *
     * @return list<array<string, mixed>>
     */
    private function buildSteps(User $owner, WorkRequest $request): array
    {
        $hasManager = ! $owner->isManager() && User::query()
            ->where('department_id', $owner->department_id)
            ->where('role', Role::Manager)
            ->where('is_active', true)
            ->exists();

        $steps = ApprovalRule::query()->with('user')
            ->where('type', $request->type)
            ->orderBy('position')->orderBy('id')
            ->get()
            ->filter(fn (ApprovalRule $rule) => $rule->min_amount === null || (float) $request->amount > (float) $rule->min_amount)
            ->filter(fn (ApprovalRule $rule) => match ($rule->approver) {
                ApproverType::Manager => $hasManager,
                ApproverType::Admin => true,
                ApproverType::User => $rule->user->is_active && $rule->user_id !== $owner->id,
            })
            ->values()
            ->map(fn (ApprovalRule $rule, int $i) => [
                'position' => $i + 1,
                'approver' => $rule->approver,
                'user_id' => $rule->user_id,
                'sla_hours' => $rule->sla_hours,
                'status' => StepStatus::Waiting,
            ])
            ->all();

        return $steps ?: [[
            'position' => 1, 'approver' => ApproverType::Admin, 'sla_hours' => 48, 'status' => StepStatus::Waiting,
        ]];
    }

    /** Son onay departman bütçesini aşacaksa, karar sistem yöneticisine bırakılır. */
    private function addBudgetStepIfNeeded(WorkRequest $request, User $by): void
    {
        $step = $request->activeStep;
        $isLast = $request->steps()->where('status', StepStatus::Waiting)->doesntExist();

        if ($isLast && ! $by->isAdmin() && $step->approver !== ApproverType::Admin
            && $this->budgets->impact($request, lock: true)?->exceeds) {
            $request->steps()->create([
                'position' => $step->position + 1, 'approver' => ApproverType::Admin,
                'sla_hours' => 48, 'status' => StepStatus::Waiting,
            ]);
        }
    }

    /** Sıradaki adımı başlatır. Adım kalmadıysa false döner. */
    private function activateNext(WorkRequest $request): bool
    {
        $next = $request->steps()->where('status', StepStatus::Waiting)->first();
        $next?->update([
            'status' => StepStatus::Active,
            'due_at' => $this->clock->addHours(now(), $next->sla_hours),
        ]);
        $request->unsetRelation('activeStep');

        return $next !== null;
    }

    private function closeStep(WorkRequest $request, StepStatus $status, User $by): void
    {
        $request->activeStep->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);
    }

    private function skipRemaining(WorkRequest $request): void
    {
        $request->steps()
            ->whereIn('status', [StepStatus::Waiting, StepStatus::Active])
            ->update(['status' => StepStatus::Skipped]);
    }

    /**
     * Talebi kilitler, yetkiyi güncel duruma göre yeniden kontrol eder, sonra değişikliği yapar.
     * Böylece iki kişi aynı anda karar verirse ikincisi reddedilir.
     */
    private function transition(WorkRequest $request, User $by, string $ability, callable $change): WorkRequest
    {
        return DB::transaction(function () use ($request, $by, $ability, $change) {
            $fresh = WorkRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($by)->authorize($ability, $fresh);
            $change($fresh);
            $fresh->save();

            return $fresh;
        }, attempts: 3);
    }

    /** @param array<string, mixed> $data */
    private function checkLeave(User $user, array $data): int
    {
        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        $days = $this->clock->workingDays($start, $end);
        $remaining = $this->leave->remainingDays($user, $start->year);

        $error = match (true) {
            $days === 0 => 'Seçtiğin aralıkta iş günü yok.',
            $this->leave->overlaps($user, $start, $end) => 'Bu tarihlerle çakışan başka bir izin talebin var.',
            $days > $remaining => "Bu talep {$days} iş günü, kalan izin hakkın {$remaining} gün.",
            default => null,
        };

        if ($error) {
            throw ValidationException::withMessages(['end_date' => $error]);
        }

        return $days;
    }

    private function finalize(WorkRequest $request, RequestStatus $status): void
    {
        $request->status = $status;
        $request->decided_at = now();
        $request->decision_minutes = (int) $request->created_at->diffInMinutes(now());
    }

    private function log(WorkRequest $request, User $by, string $action, ?string $note = null, ?User $principal = null): void
    {
        $request->events()->create([
            'user_id' => $by->id,
            'on_behalf_of' => $principal && $principal->id !== $by->id ? $principal->id : null,
            'action' => $action,
            'note' => $note,
        ]);
    }

    private function notifyDeciders(WorkRequest $request): void
    {
        $this->notify($this->approvers->deciders($request), $request, 'waiting');
    }

    /** @param Collection<int, User> $people */
    private function notify(Collection $people, WorkRequest $request, string $kind): void
    {
        if (config('requests.notify')) {
            Notification::send($people, new RequestUpdate($request, $kind));
        }
    }
}
