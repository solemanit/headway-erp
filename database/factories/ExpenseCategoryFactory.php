<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\ExpenseCategory;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Expense category mapped to a new operating-expense account. Names never
 * collide with the categories seeded by ExpenseCategorySeeder.
 *
 * @extends Factory<ExpenseCategory>
 */
class ExpenseCategoryFactory extends Factory
{
    use GeneratesBangladeshiData;

    private const array NAMES = [
        'Printing & Stationery', 'Generator Fuel', 'Entertainment', 'Cleaning & Janitorial', 'Courier & Postage',
        'Water Bill', 'Gas Bill', 'Bank Charges', 'Training Materials', 'Events & Seminars',
        'Lab Consumables', 'Trade License & Fees', 'Staff Welfare', 'Mobile Recharge', 'Office Supplies',
    ];

    private const array BRANCHES = ['', ' - Dhanmondi', ' - Uttara', ' - Mirpur', ' - Chattogram', ' - Sylhet', ' - Gulshan', ' - Motijheel'];

    public function definition(): array
    {
        $pool = [];
        foreach (self::NAMES as $name) {
            foreach (self::BRANCHES as $branch) {
                $pool[] = $name.$branch;
            }
        }

        return [
            'name' => $this->uniqueFromPool($pool),
            'code' => 'EC-'.fake()->unique()->numberBetween(100, 99999),
            'description' => null,
            'account_id' => Account::factory()->expense(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withoutAccount(): static
    {
        return $this->state(['account_id' => null]);
    }
}
