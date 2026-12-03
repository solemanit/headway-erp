<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum ExpensePaymentStatus: string
{
    use EnumHelpers;

    case Paid = 'paid';
    case Unpaid = 'unpaid';
}
