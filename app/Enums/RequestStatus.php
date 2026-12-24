<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Onay bekliyor',
            self::Approved => 'Onaylandı',
            self::Completed => 'Tamamlandı',
            self::Rejected => 'Reddedildi',
            self::Cancelled => 'İptal edildi',
        };
    }

    /** İzin bakiyesinden düşülen durumlar. @return list<self> */
    public static function countsAgainstLeave(): array
    {
        return [self::Pending, self::Approved];
    }
}
