<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum AdjustmentType: string
{
    use EnumHelpers;

    case Waiver = 'waiver';
    case Discount = 'discount';
    case Surcharge = 'surcharge';
    case LateFee = 'late_fee';
    case Correction = 'correction';
    case Cancellation = 'cancellation';
    case Transfer = 'transfer';
}
