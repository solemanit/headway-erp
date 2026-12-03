<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeds the default expense categories mapped to their expense accounts
 * (ARCHITECTURE §6.5). Requires ChartOfAccountsSeeder. Idempotent, keyed by
 * name (soft-deleted categories included, and left deleted): code and account
 * are only filled in when missing, so administrator re-mappings survive.
 */
class ExpenseCategorySeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string, 2: string}> name => [code, account code, description] */
    public const array CATEGORIES = [
        'Office Rent' => ['RENT', '5100', 'Monthly rent for campus and office premises.'],
        'Employee Salary' => ['SALARY', '5200', 'Salaries, wages and instructor honorariums.'],
        'Internet Bill' => ['INTERNET', '5300', 'Broadband and backup internet connections.'],
        'Electricity Bill' => ['ELECTRIC', '5400', 'Electricity (DESCO / DPDC / PDB) bills.'],
        'Marketing' => ['MARKETING', '5500', 'Online ads, printing, banners and promotional events.'],
        'Transportation' => ['TRANSPORT', '5600', 'Local conveyance, ride sharing and delivery costs.'],
        'Equipment Purchase' => ['EQUIPMENT', '5700', 'Low-value equipment and accessories expensed on purchase.'],
        'Software Subscription' => ['SOFTWARE', '5800', 'SaaS tools, licenses and cloud services.'],
        'Maintenance' => ['MAINTENANCE', '5850', 'Repairs and maintenance of equipment and premises.'],
        'Other Expenses' => ['OTHER', '5900', 'Miscellaneous operating expenses.'],
    ];

    public function run(): void
    {
        AuditLogger::withoutAuditing(function (): void {
            $accounts = Account::query()
                ->whereIn('code', array_column(self::CATEGORIES, 1))
                ->pluck('id', 'code');

            foreach (self::CATEGORIES as $name => [$code, $accountCode, $description]) {
                $accountId = $accounts[$accountCode]
                    ?? throw new RuntimeException("Account {$accountCode} is missing. Run ChartOfAccountsSeeder first.");

                $category = ExpenseCategory::withTrashed()->firstOrNew(['name' => $name]);

                if (! $category->exists) {
                    $category->fill(['description' => $description, 'is_active' => true]);
                }

                if (blank($category->code)) {
                    $category->code = $code;
                }

                if ($category->account_id === null) {
                    $category->account_id = $accountId;
                }

                if ($category->isDirty()) {
                    $category->save();
                }
            }
        });
    }
}
