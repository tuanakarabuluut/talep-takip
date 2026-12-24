<?php

namespace App\Models;

use App\Enums\ApproverType;
use App\Enums\StepStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestStep extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'position', 'approver', 'user_id', 'sla_hours', 'status', 'due_at',
        'reminded_at', 'escalated_at', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'approver' => ApproverType::class,
            'status' => StepStatus::class,
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
            'escalated_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function workRequest(): BelongsTo
    {
        return $this->belongsTo(WorkRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return $this->approver === ApproverType::User ? $this->user->name : $this->approver->label();
    }

    public function isOverdue(): bool
    {
        return $this->status === StepStatus::Active && $this->due_at->isPast();
    }
}
