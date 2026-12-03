<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum EmploymentType: string
{
    use EnumHelpers;

    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contract = 'contract';
    case Intern = 'intern';
    case Visiting = 'visiting';
}
