<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum DiscountType: string
{
    use EnumHelpers;

    case None = 'none';
    case Fixed = 'fixed';
    case Percentage = 'percentage';
}
