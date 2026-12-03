<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum EnrollmentStatus: string
{
    use EnumHelpers;

    case PendingApproval = 'pending_approval';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Transferred = 'transferred';
    case Rejected = 'rejected';
}
