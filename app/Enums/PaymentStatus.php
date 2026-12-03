<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum PaymentStatus: string
{
    use EnumHelpers;

    case Completed = 'completed';
    case Voided = 'voided';
}
