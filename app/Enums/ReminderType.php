<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum ReminderType: string
{
    use EnumHelpers;

    case Upcoming = 'upcoming';
    case Overdue = 'overdue';
    case Manual = 'manual';
}
