<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum DiscountCategory: string
{
    use EnumHelpers;

    case General = 'general';
    case Promotional = 'promotional';
    case SpecialApproval = 'special_approval';
    case Scholarship = 'scholarship';
}
