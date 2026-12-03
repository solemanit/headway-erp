<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum DurationUnit: string
{
    use EnumHelpers;

    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';
}
