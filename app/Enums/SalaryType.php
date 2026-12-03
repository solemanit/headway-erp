<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum SalaryType: string
{
    use EnumHelpers;

    case Monthly = 'monthly';
    case Hourly = 'hourly';
    case PerClass = 'per_class';
}
