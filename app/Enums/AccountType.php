<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum AccountType: string
{
    use EnumHelpers;

    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    /**
     * The side on which a balance of this account type normally sits:
     * assets and expenses grow with debits; liabilities, equity and income with credits.
     *
     * @return 'debit'|'credit'
     */
    public function normalBalance(): string
    {
        return match ($this) {
            self::Asset, self::Expense => 'debit',
            self::Liability, self::Equity, self::Income => 'credit',
        };
    }

    public function isDebitNormal(): bool
    {
        return $this->normalBalance() === 'debit';
    }
}
