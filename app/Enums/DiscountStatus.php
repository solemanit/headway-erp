<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum DiscountStatus: string
{
    use EnumHelpers;

    case NotRequired = 'not_required';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
