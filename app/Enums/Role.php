<?php

namespace App\Enums;

enum Role: string
{
    case Employee = 'employee';
    case Manager = 'manager';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Çalışan',
            self::Manager => 'Departman yöneticisi',
            self::Admin => 'Sistem yöneticisi',
        };
    }
}
