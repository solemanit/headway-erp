<?php

namespace Database\Seeders;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Models\Account;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;

/**
 * Seeds the system chart of accounts (ARCHITECTURE §6.5). Idempotent, keyed by
 * code: the structural attributes (type, sub-type, parent, group and system
 * flags) are enforced on every run, while the name and active flag are only
 * set when an account is first created, so administrator renames and
 * deactivations survive re-seeding.
 */
class ChartOfAccountsSeeder extends Seeder
{
    /**
     * code (integer keys: PHP casts numeric string keys) => [name, type, sub_type|null (null = group account), parent code|null]
     *
     * @var array<int, array{0: string, 1: AccountType, 2: AccountSubType|null, 3: string|null}>
     */
    public const array ACCOUNTS = [
        '1000' => ['Assets', AccountType::Asset, null, null],
        '1100' => ['Current Assets', AccountType::Asset, null, '1000'],
        '1110' => ['Cash in Hand', AccountType::Asset, AccountSubType::Cash, '1100'],
        '1120' => ['Mobile Financial Services', AccountType::Asset, null, '1100'],
        '1121' => ['bKash Account', AccountType::Asset, AccountSubType::MobileWallet, '1120'],
        '1122' => ['Nagad Account', AccountType::Asset, AccountSubType::MobileWallet, '1120'],
        '1130' => ['Bank Accounts', AccountType::Asset, null, '1100'],
        '1131' => ['Main Bank Account', AccountType::Asset, AccountSubType::Bank, '1130'],
        '1132' => ['Card Settlement Account', AccountType::Asset, AccountSubType::Bank, '1130'],
        '1150' => ['Accounts Receivable - Students', AccountType::Asset, AccountSubType::Receivable, '1100'],
        '1160' => ['Advances & Prepayments', AccountType::Asset, AccountSubType::CurrentAsset, '1100'],
        '1200' => ['Fixed Assets', AccountType::Asset, null, '1000'],
        '1210' => ['Office Equipment', AccountType::Asset, AccountSubType::FixedAsset, '1200'],
        '1220' => ['Furniture & Fixtures', AccountType::Asset, AccountSubType::FixedAsset, '1200'],
        '1230' => ['Computers & IT Equipment', AccountType::Asset, AccountSubType::FixedAsset, '1200'],
        '2000' => ['Liabilities', AccountType::Liability, null, null],
        '2100' => ['Current Liabilities', AccountType::Liability, null, '2000'],
        '2110' => ['Accounts Payable', AccountType::Liability, AccountSubType::Payable, '2100'],
        '2120' => ['VAT / Tax Payable', AccountType::Liability, AccountSubType::TaxPayable, '2100'],
        '2130' => ['Salaries Payable', AccountType::Liability, AccountSubType::CurrentLiability, '2100'],
        '2140' => ['Other Payables', AccountType::Liability, AccountSubType::CurrentLiability, '2100'],
        '2200' => ['Long-term Liabilities', AccountType::Liability, null, '2000'],
        '2210' => ['Long-term Loans', AccountType::Liability, AccountSubType::LongTermLiability, '2200'],
        '3000' => ['Equity', AccountType::Equity, null, null],
        '3100' => ["Owner's Capital", AccountType::Equity, AccountSubType::Capital, '3000'],
        '3200' => ['Retained Earnings', AccountType::Equity, AccountSubType::RetainedEarnings, '3000'],
        '3300' => ["Owner's Drawings", AccountType::Equity, AccountSubType::Drawings, '3000'],
        '4000' => ['Income', AccountType::Income, null, null],
        '4100' => ['Course Fee Income', AccountType::Income, AccountSubType::CourseIncome, '4000'],
        '4200' => ['Other Income', AccountType::Income, AccountSubType::OtherIncome, '4000'],
        '4300' => ['Service Income', AccountType::Income, AccountSubType::ServiceIncome, '4000'],
        '4900' => ['Fee Adjustments & Waivers', AccountType::Income, AccountSubType::ContraIncome, '4000'],
        '5000' => ['Expenses', AccountType::Expense, null, null],
        '5100' => ['Office Rent', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5200' => ['Salaries & Wages', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5300' => ['Internet Bill', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5400' => ['Electricity Bill', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5500' => ['Marketing & Advertising', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5600' => ['Transportation', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5700' => ['Equipment Purchase', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5800' => ['Software Subscriptions', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5850' => ['Repairs & Maintenance', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
        '5900' => ['Other Expenses', AccountType::Expense, AccountSubType::OperatingExpense, '5000'],
    ];

    public function run(): void
    {
        AuditLogger::withoutAuditing(function (): void {
            /** @var array<string, int> $ids code => id */
            $ids = [];

            // Parents are always listed before their children.
            foreach (self::ACCOUNTS as $code => [$name, $type, $subType, $parentCode]) {
                $account = Account::query()->firstOrNew(['code' => (string) $code]);

                $account->fill([
                    'type' => $type,
                    'sub_type' => $subType,
                    'parent_id' => $parentCode === null ? null : $ids[$parentCode],
                    'is_group' => $subType === null,
                    'is_system' => true,
                ]);

                if (! $account->exists) {
                    $account->fill(['name' => $name, 'is_active' => true]);
                }

                if ($account->isDirty()) {
                    $account->save();
                }

                $ids[(string) $code] = $account->getKey();
            }
        });
    }
}
