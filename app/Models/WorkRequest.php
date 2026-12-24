<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\StepStatus;
use App\Services\ApproverResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkRequest extends Model
{
    protected $fillable = [
        'user_id', 'department_id', 'type', 'status', 'title', 'description',
        'start_date', 'end_date', 'leave_days', 'quantity', 'amount',
        'decided_at', 'decision_minutes', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'status' => RequestStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'amount' => 'decimal:2',
            'quantity' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class)->orderBy('id');
    }

    public function code(): string
    {
        return 'TLP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(RequestStep::class)->orderBy('position');
    }

    /** Şu an karar bekleyen adım */
    public function activeStep(): HasOne
    {
        return $this->hasOne(RequestStep::class)->where('request_steps.status', StepStatus::Active);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** Kullanıcının görmeye yetkili olduğu talepler. WorkRequestPolicy::view ile aynı kural. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where('work_requests.user_id', $user->id)
            ->when($user->isManager(), fn (Builder $q) => $q->orWhere('work_requests.department_id', $user->department_id))
            ->orWhere(fn (Builder $q) => $q->awaiting($user))
            ->orWhereHas('events', fn (Builder $e) => $e->where('request_events.user_id', $user->id)));
    }

    /** Kullanıcının kararını bekleyen talepler. */
    public function scopeAwaiting(Builder $query, User $user): void
    {
        app(ApproverResolver::class)->scopeAwaiting($query, $user);
    }
}
