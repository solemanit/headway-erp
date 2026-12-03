<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum PeriodStatus: string
{
    use EnumHelpers;

    case Open = 'open';
    case Closed = 'closed';
}
