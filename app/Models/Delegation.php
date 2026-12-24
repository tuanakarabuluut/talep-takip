<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir onaycının belirli tarihlerde yetkisini başka birine bırakması. */
class Delegation extends Model
{
    protected $fillable = ['user_id', 'delegate_id', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function scopeToday(Builder $query): void
    {
        $query->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today());
    }
}
