<?php

namespace Database\Factories;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A postable (non-group), active, non-system account. Codes are five digits
 * starting with the type digit (1 asset … 5 expense), so they never collide with
 * the four-digit codes seeded by ChartOfAccountsSeeder.
 *
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    /** @var array<string, list<string>> sub-type => realistic names */
    private const array NAMES = [
        'cash' => ['Petty Cash - Dhanmondi Branch', 'Petty Cash - Uttara Branch', 'Front Desk Cash Box'],
        'bank' => ['Dutch-Bangla Bank - Current A/C', 'BRAC Bank - SND A/C', 'The City Bank - Current A/C', 'Islami Bank Bangladesh - Al-Wadiah A/C'],
        'mobile_wallet' => ['bKash Merchant Account', 'Nagad Merchant Account', 'Rocket Merchant Account'],
        'receivable' => ['Corporate Training Receivable', 'Staff Advance Receivable'],
        'current_asset' => ['Security Deposit - Office Rent', 'Prepaid Software Licenses'],
        'fixed_asset' => ['Projectors & AV Equipment', 'Lab Computers - Uttara Branch', 'Generator & IPS'],
        'payable' => ['Vendor Payable - Ryans Computers', 'Vendor Payable - Star Tech'],
        'tax_payable' => ['Withholding Tax Payable', 'Source VAT Payable'],
        'current_liability' => ['Accrued Utilities', 'Student Security Deposits'],
        'long_term_liability' => ['Bank Loan - BRAC Bank SME'],
        'capital' => ['Partner Capital - Managing Director'],
        'retained_earnings' => ['Prior Year Retained Earnings'],
        'drawings' => ['Partner Drawings'],
        'course_income' => ['Corporate Training Income', 'Weekend Workshop Fees'],
        'other_income' => ['Certificate Re-issue Fees', 'Bank Interest Income'],
        'service_income' => ['Lab Rental Income', 'Exam Centre Service Fees'],
        'contra_income' => ['Scholarship Discounts'],
        'operating_expense' => ['Printing & Stationery', 'Generator Fuel', 'Cleaning Services', 'Courier Charges', 'Entertainment', 'Training Materials'],
    ];

    private const array GROUP_NOUNS = ['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expenses'];

    private const array TYPE_DIGITS = ['asset' => '1', 'liability' => '2', 'equity' => '3', 'income' => '4', 'expense' => '5'];

    public function definition(): array
    {
        $subType = fake()->randomElement(AccountSubType::cases());

        return $this->attributesFor($subType->accountType(), $subType);
    }

    public function ofType(AccountType $type, ?AccountSubType $subType = null): static
    {
        $subType ??= fake()->randomElement(AccountSubType::forType($type));

        return $this->state(fn () => $this->attributesFor($type, $subType));
    }

    public function asset(): static
    {
        return $this->ofType(AccountType::Asset, AccountSubType::CurrentAsset);
    }

    public function liability(): static
    {
        return $this->ofType(AccountType::Liability, AccountSubType::CurrentLiability);
    }

    public function equity(): static
    {
        return $this->ofType(AccountType::Equity, AccountSubType::Capital);
    }

    public function income(): static
    {
        return $this->ofType(AccountType::Income, AccountSubType::OtherIncome);
    }

    public function expense(): static
    {
        return $this->ofType(AccountType::Expense, AccountSubType::OperatingExpense);
    }

    public function cash(): static
    {
        return $this->ofType(AccountType::Asset, AccountSubType::Cash);
    }

    public function bank(): static
    {
        return $this->ofType(AccountType::Asset, AccountSubType::Bank);
    }

    public function mobileWallet(): static
    {
        return $this->ofType(AccountType::Asset, AccountSubType::MobileWallet);
    }

    public function receivable(): static
    {
        return $this->ofType(AccountType::Asset, AccountSubType::Receivable);
    }

    public function payable(): static
    {
        return $this->ofType(AccountType::Liability, AccountSubType::Payable);
    }

    /** A group (header) account: no sub-type, never posted to. */
    public function group(?AccountType $type = null): static
    {
        return $this->state(function () use ($type) {
            $type ??= fake()->randomElement(AccountType::cases());

            return [
                'code' => $this->codeFor($type),
                'name' => fake()->randomElement(['Branch', 'Project', 'Regional']).' '.self::GROUP_NOUNS[$type->value],
                'type' => $type,
                'sub_type' => null,
                'is_group' => true,
            ];
        });
    }

    /** A child of the given account, inheriting its type (and sub-type when the parent has one). */
    public function childOf(Account $parent): static
    {
        return $this->state(fn () => [
            ...$this->attributesFor($parent->type, $parent->sub_type ?? fake()->randomElement(AccountSubType::forType($parent->type))),
            'parent_id' => $parent->getKey(),
        ]);
    }

    public function system(): static
    {
        return $this->state(['is_system' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /** @return array<string, mixed> */
    private function attributesFor(AccountType $type, AccountSubType $subType): array
    {
        return [
            'code' => $this->codeFor($type),
            'name' => fake()->randomElement(self::NAMES[$subType->value]),
            'type' => $type,
            'sub_type' => $subType,
            'parent_id' => null,
            'is_group' => false,
            'is_system' => false,
            'is_active' => true,
            'description' => null,
        ];
    }

    private function codeFor(AccountType $type): string
    {
        return self::TYPE_DIGITS[$type->value].fake()->unique()->numberBetween(1000, 9999);
    }
}
