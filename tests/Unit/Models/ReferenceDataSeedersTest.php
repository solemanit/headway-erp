<?php

namespace Tests\Unit\Models;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CourseCategory;
use App\Models\Department;
use App\Models\Designation;
use App\Models\ExpenseCategory;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CourseCategorySeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ReferenceDataSeedersTest extends TestCase
{
    use RefreshDatabase;

    /** code => [name, type, sub_type|null, parent code|null] — ARCHITECTURE §6.5, written out independently of the seeder. */
    private const array EXPECTED_CHART = [
        '1000' => ['Assets', 'asset', null, null],
        '1100' => ['Current Assets', 'asset', null, '1000'],
        '1110' => ['Cash in Hand', 'asset', 'cash', '1100'],
        '1120' => ['Mobile Financial Services', 'asset', null, '1100'],
        '1121' => ['bKash Account', 'asset', 'mobile_wallet', '1120'],
        '1122' => ['Nagad Account', 'asset', 'mobile_wallet', '1120'],
        '1130' => ['Bank Accounts', 'asset', null, '1100'],
        '1131' => ['Main Bank Account', 'asset', 'bank', '1130'],
        '1132' => ['Card Settlement Account', 'asset', 'bank', '1130'],
        '1150' => ['Accounts Receivable - Students', 'asset', 'receivable', '1100'],
        '1160' => ['Advances & Prepayments', 'asset', 'current_asset', '1100'],
        '1200' => ['Fixed Assets', 'asset', null, '1000'],
        '1210' => ['Office Equipment', 'asset', 'fixed_asset', '1200'],
        '1220' => ['Furniture & Fixtures', 'asset', 'fixed_asset', '1200'],
        '1230' => ['Computers & IT Equipment', 'asset', 'fixed_asset', '1200'],
        '2000' => ['Liabilities', 'liability', null, null],
        '2100' => ['Current Liabilities', 'liability', null, '2000'],
        '2110' => ['Accounts Payable', 'liability', 'payable', '2100'],
        '2120' => ['VAT / Tax Payable', 'liability', 'tax_payable', '2100'],
        '2130' => ['Salaries Payable', 'liability', 'current_liability', '2100'],
        '2140' => ['Other Payables', 'liability', 'current_liability', '2100'],
        '2200' => ['Long-term Liabilities', 'liability', null, '2000'],
        '2210' => ['Long-term Loans', 'liability', 'long_term_liability', '2200'],
        '3000' => ['Equity', 'equity', null, null],
        '3100' => ["Owner's Capital", 'equity', 'capital', '3000'],
        '3200' => ['Retained Earnings', 'equity', 'retained_earnings', '3000'],
        '3300' => ["Owner's Drawings", 'equity', 'drawings', '3000'],
        '4000' => ['Income', 'income', null, null],
        '4100' => ['Course Fee Income', 'income', 'course_income', '4000'],
        '4200' => ['Other Income', 'income', 'other_income', '4000'],
        '4300' => ['Service Income', 'income', 'service_income', '4000'],
        '4900' => ['Fee Adjustments & Waivers', 'income', 'contra_income', '4000'],
        '5000' => ['Expenses', 'expense', null, null],
        '5100' => ['Office Rent', 'expense', 'operating_expense', '5000'],
        '5200' => ['Salaries & Wages', 'expense', 'operating_expense', '5000'],
        '5300' => ['Internet Bill', 'expense', 'operating_expense', '5000'],
        '5400' => ['Electricity Bill', 'expense', 'operating_expense', '5000'],
        '5500' => ['Marketing & Advertising', 'expense', 'operating_expense', '5000'],
        '5600' => ['Transportation', 'expense', 'operating_expense', '5000'],
        '5700' => ['Equipment Purchase', 'expense', 'operating_expense', '5000'],
        '5800' => ['Software Subscriptions', 'expense', 'operating_expense', '5000'],
        '5850' => ['Repairs & Maintenance', 'expense', 'operating_expense', '5000'],
        '5900' => ['Other Expenses', 'expense', 'operating_expense', '5000'],
    ];

    /** Account codes referenced by config('erp.accounts') (ARCHITECTURE §6.5) — must exist and be postable. */
    private const array MAPPED_CODES = ['1110', '1121', '1122', '1131', '1132', '1150', '2110', '2120', '3100', '3200', '4100', '4200', '4300', '4900'];

    private const array EXPECTED_EXPENSE_CATEGORIES = [
        'Office Rent' => '5100', 'Employee Salary' => '5200', 'Internet Bill' => '5300', 'Electricity Bill' => '5400',
        'Marketing' => '5500', 'Transportation' => '5600', 'Equipment Purchase' => '5700',
        'Software Subscription' => '5800', 'Maintenance' => '5850', 'Other Expenses' => '5900',
    ];

    public function test_chart_of_accounts_seeder_produces_the_exact_hierarchy(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);

        $accounts = Account::query()->with('parent')->get()->keyBy('code');
        $this->assertCount(count(self::EXPECTED_CHART), $accounts);

        foreach (self::EXPECTED_CHART as $code => [$name, $type, $subType, $parentCode]) {
            $account = $accounts[(string) $code];
            $this->assertSame($name, $account->name, "{$code} name");
            $this->assertSame($type, $account->type->value, "{$code} type");
            $this->assertSame($subType, $account->sub_type?->value, "{$code} sub_type");
            $this->assertSame($parentCode, $account->parent?->code, "{$code} parent");
            $this->assertSame($subType === null, $account->is_group, "{$code} group flag");
            $this->assertTrue($account->is_system, "{$code} system flag");
            $this->assertTrue($account->is_active, "{$code} active flag");
        }
    }

    public function test_chart_of_accounts_children_share_their_parents_type_and_leaves_match_sub_types(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);

        foreach (Account::query()->with('parent', 'children')->get() as $account) {
            if ($account->parent !== null) {
                $this->assertSame($account->parent->type, $account->type, "{$account->code} type must equal its parent's.");
                $this->assertTrue($account->parent->is_group, "{$account->code} must hang under a group account.");
            }

            if ($account->is_group) {
                $this->assertNull($account->sub_type);
                $this->assertNotEmpty($account->children, "Group {$account->code} has no children.");
            } else {
                $this->assertSame($account->type, $account->sub_type->accountType(), "{$account->code} sub_type/type mismatch.");
                $this->assertEmpty($account->children);
            }
        }

        $roots = Account::query()->roots()->orderBy('code')->get();
        $this->assertSame(['1000', '2000', '3000', '4000', '5000'], $roots->pluck('code')->all());
        $this->assertSame(AccountType::cases(), $roots->pluck('type')->all());
    }

    public function test_configured_system_accounts_exist_and_are_postable(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);

        foreach (self::MAPPED_CODES as $code) {
            $account = Account::query()->where('code', $code)->firstOrFail();
            $this->assertTrue($account->isPostable(), "{$code} must be postable.");
        }

        $this->assertSame(['1110', '1121', '1122', '1131', '1132'], Account::query()->cashLike()->orderBy('code')->pluck('code')->all());
    }

    public function test_chart_of_accounts_seeder_is_idempotent_and_keeps_admin_edits(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $before = Account::query()->orderBy('id')->get(['id', 'code', 'parent_id'])->toArray();

        Account::query()->where('code', '1131')->firstOrFail()->update(['name' => 'Dutch-Bangla Bank - Current A/C']);
        Account::query()->where('code', '1122')->firstOrFail()->update(['is_active' => false]);

        $this->seed(ChartOfAccountsSeeder::class);

        $this->assertSame($before, Account::query()->orderBy('id')->get(['id', 'code', 'parent_id'])->toArray());
        $this->assertSame('Dutch-Bangla Bank - Current A/C', Account::query()->where('code', '1131')->value('name'));
        $this->assertFalse(Account::query()->where('code', '1122')->firstOrFail()->is_active);
    }

    public function test_seeders_do_not_write_audit_entries(): void
    {
        $this->seed([ChartOfAccountsSeeder::class, ExpenseCategorySeeder::class, CourseCategorySeeder::class, DepartmentSeeder::class]);

        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_expense_category_seeder_maps_every_category_to_its_expense_account(): void
    {
        $this->seed([ChartOfAccountsSeeder::class, ExpenseCategorySeeder::class]);

        $categories = ExpenseCategory::query()->with('account')->get()->keyBy('name');
        $this->assertCount(10, $categories);

        foreach (self::EXPECTED_EXPENSE_CATEGORIES as $name => $code) {
            $category = $categories[$name];
            $this->assertSame($code, $category->account->code, "{$name} account");
            $this->assertSame(AccountType::Expense, $category->account->type, "{$name} must map to an expense account.");
            $this->assertTrue($category->account->isPostable());
            $this->assertNotEmpty($category->code);
            $this->assertTrue($category->is_active);
        }
    }

    public function test_expense_category_seeder_is_idempotent_and_keeps_remapped_accounts(): void
    {
        $this->seed([ChartOfAccountsSeeder::class, ExpenseCategorySeeder::class]);

        $other = Account::query()->where('code', '5900')->value('id');
        ExpenseCategory::query()->where('name', 'Maintenance')->firstOrFail()->update(['account_id' => $other]);
        ExpenseCategory::query()->where('name', 'Transportation')->firstOrFail()->delete();

        $this->seed(ExpenseCategorySeeder::class);

        $this->assertSame(10, ExpenseCategory::withTrashed()->count());
        $this->assertSame(9, ExpenseCategory::query()->count(), 'A deleted category is not resurrected.');
        $this->assertSame($other, ExpenseCategory::query()->where('name', 'Maintenance')->value('account_id'));
    }

    public function test_expense_category_seeder_requires_the_chart_of_accounts(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ChartOfAccountsSeeder');

        $this->seed(ExpenseCategorySeeder::class);
    }

    public function test_course_category_seeder(): void
    {
        $this->seed(CourseCategorySeeder::class);
        $this->seed(CourseCategorySeeder::class);

        $this->assertSame(
            ['Digital Marketing', 'Graphic Design', 'Networking', 'Office Applications', 'Programming', 'Web Development'],
            CourseCategory::query()->orderBy('name')->pluck('name')->all(),
        );
        $this->assertSame('web-development', CourseCategory::query()->where('name', 'Web Development')->value('slug'));
        $this->assertSame(6, CourseCategory::query()->active()->count());
    }

    public function test_department_seeder_creates_departments_with_designations_idempotently(): void
    {
        $this->seed(DepartmentSeeder::class);
        $designations = Designation::query()->count();
        $this->seed(DepartmentSeeder::class);

        $departments = Department::query()->withCount('designations')->get()->keyBy('name');
        $this->assertSame(['Academic', 'Accounts & Finance', 'Administration', 'Admission', 'IT Support'], $departments->keys()->sort()->values()->all());
        foreach ($departments as $department) {
            $this->assertGreaterThanOrEqual(2, $department->designations_count, $department->name);
            $this->assertLessThanOrEqual(4, $department->designations_count, $department->name);
            $this->assertNotNull($department->code);
        }
        $this->assertSame($designations, Designation::query()->count());
        $this->assertTrue(Designation::query()->where('name', 'Instructor')->firstOrFail()->department->is($departments['Academic']));
    }
}
