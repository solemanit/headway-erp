<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum EmployeeAttendanceStatus: string
{
    use EnumHelpers;

    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';
    case HalfDay = 'half_day';
    case Leave = 'leave';
    case Holiday = 'holiday';
}
