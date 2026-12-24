<?php

namespace App\Enums;

enum RequestType: string
{
    case Leave = 'leave';
    case Material = 'material';
    case It = 'it';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Yıllık izin',
            self::Material => 'Malzeme',
            self::It => 'IT desteği',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Leave => 'Tarih aralığı seç, iş günü otomatik hesaplanır.',
            self::Material => 'Satın alınacak ürün, adet ve tahmini tutar.',
            self::It => 'Arıza, yazılım kurulumu veya erişim isteği.',
        };
    }
}
