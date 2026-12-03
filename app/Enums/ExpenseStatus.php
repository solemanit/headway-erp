<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum ExpenseStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
