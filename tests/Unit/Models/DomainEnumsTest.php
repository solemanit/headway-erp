<?php

namespace Tests\Unit\Models;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Enums\AdjustmentType;
use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\DiscountCategory;
use App\Enums\DiscountStatus;
use App\Enums\DiscountType;
use App\Enums\DurationUnit;
use App\Enums\EmployeeAttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\Gender;
use App\Enums\InstallmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\JournalStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\PeriodStatus;
use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\SalaryType;
use App\Enums\StudentAttendanceStatus;
use App\Enums\StudentStatus;
use App\Enums\VoucherType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DomainEnumsTest extends TestCase
{
    /** @return iterable<string, array{class-string, list<string>}> enum => exact values from ARCHITECTURE §6.4 */
    public static function enums(): iterable
    {
        yield 'Gender' => [Gender::class, ['male', 'female', 'other']];
        yield 'EmploymentType' => [EmploymentType::class, ['full_time', 'part_time', 'contract', 'intern', 'visiting']];
        yield 'EmploymentStatus' => [EmploymentStatus::class, ['active', 'on_leave', 'resigned', 'terminated']];
        yield 'SalaryType' => [SalaryType::class, ['monthly', 'hourly', 'per_class']];
        yield 'DurationUnit' => [DurationUnit::class, ['days', 'weeks', 'months']];
        yield 'CourseStatus' => [CourseStatus::class, ['draft', 'active', 'inactive', 'archived']];
        yield 'DiscountType' => [DiscountType::class, ['none', 'fixed', 'percentage']];
        yield 'DiscountCategory' => [DiscountCategory::class, ['general', 'promotional', 'special_approval', 'scholarship']];
        yield 'DiscountStatus' => [DiscountStatus::class, ['not_required', 'pending', 'approved', 'rejected']];
        yield 'BatchStatus' => [BatchStatus::class, ['upcoming', 'running', 'completed', 'cancelled']];
        yield 'StudentStatus' => [StudentStatus::class, ['active', 'inactive', 'suspended', 'graduated']];
        yield 'EnrollmentStatus' => [EnrollmentStatus::class, ['pending_approval', 'active', 'completed', 'cancelled', 'transferred', 'rejected']];
        yield 'PaymentPlan' => [PaymentPlan::class, ['full', 'installment']];
        yield 'InvoiceStatus' => [InvoiceStatus::class, ['unpaid', 'partially_paid', 'paid', 'cancelled']];
        yield 'InstallmentStatus' => [InstallmentStatus::class, ['pending', 'partially_paid', 'paid', 'overdue', 'cancelled']];
        yield 'PaymentMethod' => [PaymentMethod::class, ['cash', 'bkash', 'nagad', 'bank_transfer', 'card', 'other']];
        yield 'PaymentStatus' => [PaymentStatus::class, ['completed', 'voided']];
        yield 'AdjustmentType' => [AdjustmentType::class, ['waiver', 'discount', 'surcharge', 'late_fee', 'correction', 'cancellation', 'transfer']];
        yield 'ReminderType' => [ReminderType::class, ['upcoming', 'overdue', 'manual']];
        yield 'ReminderChannel' => [ReminderChannel::class, ['mail', 'database', 'sms']];
        yield 'ReminderStatus' => [ReminderStatus::class, ['sent', 'failed', 'skipped']];
        yield 'ExpenseStatus' => [ExpenseStatus::class, ['pending', 'approved', 'rejected', 'cancelled']];
        yield 'ExpensePaymentStatus' => [ExpensePaymentStatus::class, ['paid', 'unpaid']];
        yield 'AccountType' => [AccountType::class, ['asset', 'liability', 'equity', 'income', 'expense']];
        yield 'AccountSubType' => [AccountSubType::class, [
            'cash', 'bank', 'mobile_wallet', 'receivable', 'current_asset', 'fixed_asset', 'payable', 'tax_payable',
            'current_liability', 'long_term_liability', 'capital', 'retained_earnings', 'drawings', 'course_income',
            'other_income', 'service_income', 'contra_income', 'operating_expense',
        ]];
        yield 'VoucherType' => [VoucherType::class, ['journal', 'payment', 'receipt', 'contra', 'adjustment']];
        yield 'JournalStatus' => [JournalStatus::class, ['draft', 'posted', 'reversed']];
        yield 'PeriodStatus' => [PeriodStatus::class, ['open', 'closed']];
        yield 'StudentAttendanceStatus' => [StudentAttendanceStatus::class, ['present', 'absent', 'late', 'excused']];
        yield 'EmployeeAttendanceStatus' => [EmployeeAttendanceStatus::class, ['present', 'absent', 'late', 'half_day', 'leave', 'holiday']];
    }

    /**
     * @param  class-string  $enum
     * @param  list<string>  $values
     */
    #[DataProvider('enums')]
    public function test_enum_has_exact_values_and_option_helpers(string $enum, array $values): void
    {
        $this->assertSame($values, $enum::values());

        $options = $enum::options();
        $this->assertCount(count($values), $options);
        foreach ($options as $index => $option) {
            $this->assertSame(['value', 'label'], array_keys($option));
            $this->assertSame($values[$index], $option['value']);
            $this->assertNotSame('', $option['label']);
            $this->assertSame($enum::from($values[$index])->label(), $option['label']);
        }
    }

    public function test_labels_use_headline_form_with_custom_brand_wording(): void
    {
        $this->assertSame('Cash', PaymentMethod::Cash->label());
        $this->assertSame('bKash', PaymentMethod::Bkash->label());
        $this->assertSame('Nagad', PaymentMethod::Nagad->label());
        $this->assertSame('Bank Transfer', PaymentMethod::BankTransfer->label());
        $this->assertSame('Card', PaymentMethod::Card->label());
        $this->assertSame('Other', PaymentMethod::Other->label());

        $this->assertSame('Pending Approval', EnrollmentStatus::PendingApproval->label());
        $this->assertSame('Partially Paid', InvoiceStatus::PartiallyPaid->label());
        $this->assertSame('Late Fee', AdjustmentType::LateFee->label());
        $this->assertSame('Half Day', EmployeeAttendanceStatus::HalfDay->label());
        $this->assertSame('Email', ReminderChannel::Mail->label());
        $this->assertSame('SMS', ReminderChannel::Sms->label());
    }

    public function test_account_type_normal_balance(): void
    {
        $this->assertSame('debit', AccountType::Asset->normalBalance());
        $this->assertSame('debit', AccountType::Expense->normalBalance());
        $this->assertSame('credit', AccountType::Liability->normalBalance());
        $this->assertSame('credit', AccountType::Equity->normalBalance());
        $this->assertSame('credit', AccountType::Income->normalBalance());
        $this->assertTrue(AccountType::Asset->isDebitNormal());
        $this->assertFalse(AccountType::Income->isDebitNormal());
    }

    public function test_account_sub_type_cash_like_and_type_mapping(): void
    {
        $cashLike = array_filter(AccountSubType::cases(), fn (AccountSubType $subType): bool => $subType->isCashLike());
        $this->assertSame([AccountSubType::Cash, AccountSubType::Bank, AccountSubType::MobileWallet], array_values($cashLike));
        $this->assertSame([AccountSubType::Cash, AccountSubType::Bank, AccountSubType::MobileWallet], AccountSubType::cashLike());

        $this->assertSame(AccountType::Asset, AccountSubType::Receivable->accountType());
        $this->assertSame(AccountType::Liability, AccountSubType::TaxPayable->accountType());
        $this->assertSame(AccountType::Equity, AccountSubType::Drawings->accountType());
        $this->assertSame(AccountType::Income, AccountSubType::ContraIncome->accountType());
        $this->assertSame(AccountType::Expense, AccountSubType::OperatingExpense->accountType());

        $covered = [];
        foreach (AccountType::cases() as $type) {
            foreach (AccountSubType::forType($type) as $subType) {
                $this->assertSame($type, $subType->accountType());
                $covered[] = $subType;
            }
        }
        $this->assertCount(count(AccountSubType::cases()), $covered);
    }

    public function test_voucher_type_sequence_type_and_prefix(): void
    {
        $expected = [
            'journal' => ['voucher_journal', 'JV'],
            'payment' => ['voucher_payment', 'PV'],
            'receipt' => ['voucher_receipt', 'RV'],
            'contra' => ['voucher_contra', 'CV'],
            'adjustment' => ['voucher_adjustment', 'AV'],
        ];

        foreach (VoucherType::cases() as $type) {
            $this->assertSame($expected[$type->value][0], $type->sequenceType());
            $this->assertSame($expected[$type->value][1], $type->prefix());
        }
    }

    public function test_status_helpers(): void
    {
        $this->assertFalse(JournalStatus::Draft->affectsLedger());
        $this->assertTrue(JournalStatus::Posted->affectsLedger());
        $this->assertTrue(JournalStatus::Reversed->affectsLedger());
        $this->assertSame([JournalStatus::Posted, JournalStatus::Reversed], JournalStatus::ledgerStatuses());

        $this->assertSame([InstallmentStatus::Pending, InstallmentStatus::PartiallyPaid, InstallmentStatus::Overdue], InstallmentStatus::openStatuses());
        $this->assertFalse(InstallmentStatus::Paid->isOpen());
        $this->assertFalse(InstallmentStatus::Cancelled->isOpen());

        $this->assertTrue(InvoiceStatus::Unpaid->isOutstanding());
        $this->assertTrue(InvoiceStatus::PartiallyPaid->isOutstanding());
        $this->assertFalse(InvoiceStatus::Paid->isOutstanding());
        $this->assertFalse(InvoiceStatus::Cancelled->isOutstanding());
    }
}
