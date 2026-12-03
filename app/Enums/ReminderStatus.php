<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Outcome of a payment reminder attempt (payment_reminders.status). */
enum ReminderStatus: string
{
    use EnumHelpers;

    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
