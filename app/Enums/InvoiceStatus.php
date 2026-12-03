<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum InvoiceStatus: string
{
    use EnumHelpers;

    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /** Invoices with money still owed (unpaid or partially paid). */
    public function isOutstanding(): bool
    {
        return in_array($this, self::outstandingStatuses(), true);
    }

    /** @return list<self> */
    public static function outstandingStatuses(): array
    {
        return [self::Unpaid, self::PartiallyPaid];
    }
}
