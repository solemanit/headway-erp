<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum PaymentPlan: string
{
    use EnumHelpers;

    case Full = 'full';
    case Installment = 'installment';
}
