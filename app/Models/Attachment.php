<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    protected $fillable = ['name', 'path', 'size'];

    public function workRequest(): BelongsTo
    {
        return $this->belongsTo(WorkRequest::class);
    }
}
