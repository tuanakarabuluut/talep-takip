<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiToken extends Model
{
    protected $fillable = ['user_id', 'name', 'hash', 'can_write', 'expires_at', 'last_used_at'];

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'expires_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function findValid(string $plain): ?self
    {
        return self::query()->with('user')
            ->where('hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->whereHas('user', fn ($user) => $user->where('is_active', true))
            ->first();
    }
}
