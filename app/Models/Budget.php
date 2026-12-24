<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $fillable = ['department_id', 'month', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
