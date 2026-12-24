<?php

namespace App\Models;

use App\Enums\ApproverType;
use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalRule extends Model
{
    protected $fillable = ['type', 'position', 'approver', 'user_id', 'min_amount', 'sla_hours'];

    protected function casts(): array
    {
        return ['type' => RequestType::class, 'approver' => ApproverType::class, 'min_amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
