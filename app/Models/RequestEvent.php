<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'on_behalf_of', 'action', 'note', 'created_at'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function principal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of');
    }

    public function label(): string
    {
        return match ($this->action) {
            'created' => 'Talebi açtı',
            'forwarded' => 'Onayladı, sonraki adıma gönderdi',
            'approved' => 'Onayladı',
            'rejected' => 'Reddetti',
            'completed' => 'Tamamlandı olarak işaretledi',
            'cancelled' => 'İptal etti',
            default => $this->action,
        };
    }
}
