<?php

namespace App\Enums;

enum StepStatus: string
{
    case Waiting = 'waiting';   // sırası gelmedi
    case Active = 'active';     // karar bekliyor
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Skipped = 'skipped';   // talep önceki adımda kapandı
}
