<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum EmploymentStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case OnLeave = 'on_leave';
    case Resigned = 'resigned';
    case Terminated = 'terminated';
}
