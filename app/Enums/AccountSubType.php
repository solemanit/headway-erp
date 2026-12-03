<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum AccountSubType: string
{
    use EnumHelpers;

    case Cash = 'cash';
    case Bank = 'bank';
    case MobileWallet = 'mobile_wallet';
    case Receivable = 'receivable';
    case CurrentAsset = 'current_asset';
    case FixedAsset = 'fixed_asset';
    case Payable = 'payable';
    case TaxPayable = 'tax_payable';
    case CurrentLiability = 'current_liability';
    case LongTermLiability = 'long_term_liability';
    case Capital = 'capital';
    case RetainedEarnings = 'retained_earnings';
    case Drawings = 'drawings';
    case CourseIncome = 'course_income';
    case OtherIncome = 'other_income';
    case ServiceIncome = 'service_income';
    case ContraIncome = 'contra_income';
    case OperatingExpense = 'operating_expense';

    /** Cash, bank and mobile-wallet accounts: the accounts money is received into or paid from. */
    public function isCashLike(): bool
    {
        return in_array($this, self::cashLike(), true);
    }

    /** @return list<self> */
    public static function cashLike(): array
    {
        return [self::Cash, self::Bank, self::MobileWallet];
    }

    /** The account type every account of this sub-type must have. */
    public function accountType(): AccountType
    {
        return match ($this) {
            self::Cash, self::Bank, self::MobileWallet, self::Receivable,
            self::CurrentAsset, self::FixedAsset => AccountType::Asset,
            self::Payable, self::TaxPayable, self::CurrentLiability,
            self::LongTermLiability => AccountType::Liability,
            self::Capital, self::RetainedEarnings, self::Drawings => AccountType::Equity,
            self::CourseIncome, self::OtherIncome, self::ServiceIncome,
            self::ContraIncome => AccountType::Income,
            self::OperatingExpense => AccountType::Expense,
        };
    }

    /** @return list<self> */
    public static function forType(AccountType $type): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $subType): bool => $subType->accountType() === $type,
        ));
    }
}
