<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum StudentAttendanceStatus: string
{
    use EnumHelpers;

    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';
    case Excused = 'excused';
}
