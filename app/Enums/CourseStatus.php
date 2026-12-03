<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum CourseStatus: string
{
    use EnumHelpers;

    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';
}
