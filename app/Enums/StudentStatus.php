<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum StudentStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';
    case Graduated = 'graduated';
}
