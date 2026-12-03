<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum InstallmentStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    /** An installment that still expects money (not paid and not cancelled). */
    public function isOpen(): bool
    {
        return in_array($this, self::openStatuses(), true);
    }

    /** @return list<self> */
    public static function openStatuses(): array
    {
        return [self::Pending, self::PartiallyPaid, self::Overdue];
    }
}
