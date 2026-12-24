<?php

namespace App\Enums;

enum ApproverType: string
{
    case Manager = 'manager';
    case Admin = 'admin';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Departman yöneticisi',
            self::Admin => 'Sistem yöneticisi',
            self::User => 'Belirli bir kişi',
        };
    }
}
