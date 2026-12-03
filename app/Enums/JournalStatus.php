<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum JournalStatus: string
{
    use EnumHelpers;

    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';

    /** Posted and reversed entries both count in ledger balances; drafts never do. */
    public function affectsLedger(): bool
    {
        return $this !== self::Draft;
    }

    /** @return list<self> */
    public static function ledgerStatuses(): array
    {
        return [self::Posted, self::Reversed];
    }
}
