<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum BatchStatus: string
{
    use EnumHelpers;

    case Upcoming = 'upcoming';
    case Running = 'running';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
