<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Delivery channel of a payment reminder (payment_reminders.channel). */
enum ReminderChannel: string
{
    use EnumHelpers;

    case Mail = 'mail';
    case Database = 'database';
    case Sms = 'sms';

    public function label(): string
    {
        return match ($this) {
            self::Mail => 'Email',
            self::Database => 'In-app',
            self::Sms => 'SMS',
        };
    }
}
