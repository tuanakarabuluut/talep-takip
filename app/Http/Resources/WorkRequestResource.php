<?php

namespace App\Http\Resources;

use App\Enums\RequestType;
use App\Models\RequestStep;
use App\Models\WorkRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkRequest */
class WorkRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code(),
            'type' => $this->type->value,
            'status' => $this->status->value,
            'title' => $this->title,
            'description' => $this->description,
            'requester' => ['id' => $this->user->id, 'name' => $this->user->name],
            'department' => $this->department->name,
            $this->mergeWhen($this->type === RequestType::Leave, fn () => [
                'start_date' => $this->start_date->toDateString(),
                'end_date' => $this->end_date->toDateString(),
                'leave_days' => $this->leave_days,
            ]),
            $this->mergeWhen($this->type === RequestType::Material, fn () => [
                'quantity' => $this->quantity,
                'amount' => $this->amount,
            ]),
            'is_overdue' => (bool) $this->activeStep?->isOverdue(),
            'steps' => $this->steps->map(fn (RequestStep $step) => [
                'position' => $step->position,
                'approver' => $step->label(),
                'status' => $step->status->value,
                'due_at' => $step->due_at?->toIso8601String(),
                'decided_at' => $step->decided_at?->toIso8601String(),
            ]),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
