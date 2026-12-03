<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum VoucherType: string
{
    use EnumHelpers;

    case Journal = 'journal';
    case Payment = 'payment';
    case Receipt = 'receipt';
    case Contra = 'contra';
    case Adjustment = 'adjustment';

    /** Document-number sequence type used with DocumentNumberService::next(), e.g. "voucher_receipt". */
    public function sequenceType(): string
    {
        return 'voucher_'.$this->value;
    }

    /** Voucher number prefix, e.g. "RV" in "RV-2026-00001". */
    public function prefix(): string
    {
        return match ($this) {
            self::Journal => 'JV',
            self::Payment => 'PV',
            self::Receipt => 'RV',
            self::Contra => 'CV',
            self::Adjustment => 'AV',
        };
    }
}
