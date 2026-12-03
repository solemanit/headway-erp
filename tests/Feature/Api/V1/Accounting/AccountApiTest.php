<?php

namespace Tests\Feature\Api\V1\Accounting;

use App\Models\Account;
use App\Models\ExpenseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class AccountApiTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
    }

    public function test_guests_and_users_without_permission_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/accounts'), 401);
        $this->assertApiError($this->getJson('/api/v1/accounts/tree'), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/accounts'), 403);
        $this->assertApiError($this->getJson('/api/v1/accounts/tree'), 403);
        $this->assertApiError($this->getJson('/api/v1/accounts/options'), 403);
        $this->assertApiError($this->postJson('/api/v1/accounts', ['code' => '1240', 'name' => 'Projectors', 'type' => 'asset', 'sub_type' => 'fixed_asset']), 403);
    }

    public function test_index_filters_sorts_and_searches(): void
    {
        $this->actingAsRole('Accountant');

        $response = $this->assertApiSuccess($this->getJson('/api/v1/accounts?filter[type]=liability&filter[is_group]=0&sort=-code&per_page=50'));
        $this->assertSame(['2210', '2140', '2130', '2120', '2110'], array_column($response->json('data'), 'code'));
        $response->assertJsonPath('meta.total', 5)
            ->assertJsonPath('data.0.type', 'liability')
            ->assertJsonPath('data.0.normal_balance', 'credit')
            ->assertJsonPath('data.0.can.edit', true)
            ->assertJsonPath('data.0.can.delete', false);

        $search = $this->assertApiSuccess($this->getJson('/api/v1/accounts?search=bkash'));
        $this->assertSame(['1121'], array_column($search->json('data'), 'code'));

        $this->assertApiError($this->getJson('/api/v1/accounts?filter[type]=nonsense'), 422);
        $this->assertApiError($this->getJson('/api/v1/accounts?sort=description'), 400);
    }

    public function test_tree_nests_accounts_and_rolls_up_balances(): void
    {
        $this->actingAsRole('Accountant');
        $this->postManual([['1110', '2500', '0'], ['3100', '0', '2500']]);

        $response = $this->assertApiSuccess($this->getJson('/api/v1/accounts/tree?with_balances=1'));

        $roots = collect($response->json('data'))->keyBy('code');
        $this->assertSame(['1000', '2000', '3000', '4000', '5000'], array_column($response->json('data'), 'code'));
        $this->assertSame('2500.00', $roots['1000']['balance']);
        $this->assertSame('2500.00', $roots['3000']['balance']);
        $this->assertSame('1100', $roots['1000']['children'][0]['code']);
        $this->assertSame('2026-12-15', $response->json('meta.as_of'));

        $plain = $this->assertApiSuccess($this->getJson('/api/v1/accounts/tree'));
        $this->assertArrayNotHasKey('balance', $plain->json('data.0'));
        $this->assertApiError($this->getJson('/api/v1/accounts/tree?as_of=15-12-2026'), 422);
    }

    public function test_options_are_available_to_related_permissions(): void
    {
        $this->actingAsUserWithPermissions(['expenses.create']);

        $response = $this->assertApiSuccess($this->getJson('/api/v1/accounts/options?postable=1&cash_like=1'));
        $this->assertSame(['1110', '1121', '1122', '1131', '1132'], array_column($response->json('data'), 'code'));
        $response->assertJsonPath('data.0.label', '1110 · Cash in Hand');

        $expense = $this->assertApiSuccess($this->getJson('/api/v1/accounts/options?type=expense&is_group=0&search=bill'));
        $this->assertSame(['5300', '5400'], array_column($expense->json('data'), 'code'));
    }

    public function test_options_support_the_settings_payment_mapping_filters(): void
    {
        $this->actingAsUserWithPermissions(['settings.manage']);
        $this->account('1122')->update(['is_active' => false]);

        $cashLike = $this->assertApiSuccess($this->getJson('/api/v1/accounts/options?postable=1&cash_like=1'));
        $this->assertSame(['1110', '1121', '1131', '1132'], array_column($cashLike->json('data'), 'code'));
        $this->assertSame([
            'id' => $this->account('1121')->id,
            'label' => '1121 · bKash Account',
            'code' => '1121',
            'name' => 'bKash Account',
            'type' => 'asset',
            'sub_type' => 'mobile_wallet',
            'is_group' => false,
        ], $cashLike->json('data.1'));

        $listed = $this->assertApiSuccess($this->getJson('/api/v1/accounts/options?sub_type=bank,mobile_wallet'));
        $this->assertSame(['1121', '1131', '1132'], array_column($listed->json('data'), 'code'));
        $this->assertSame(['1131'], array_column($this->getJson('/api/v1/accounts/options?sub_type=bank&search=main')->json('data'), 'code'));

        $groups = $this->assertApiSuccess($this->getJson('/api/v1/accounts/options?type=liability&is_group=1'));
        $this->assertSame(['2000', '2100', '2200'], array_column($groups->json('data'), 'code'));
        $this->assertSame([], array_filter(array_column($this->getJson('/api/v1/accounts/options?postable=1&type=asset')->json('data'), 'is_group')));

        $this->assertApiError($this->getJson('/api/v1/accounts/options?sub_type=bank,piggy_bank'), 422)
            ->assertJsonValidationErrors('sub_type.1');
        $this->assertApiError($this->getJson('/api/v1/accounts/options?type=revenue'), 422)
            ->assertJsonValidationErrors('type');
    }

    public function test_accountant_creates_and_updates_accounts(): void
    {
        $this->actingAsRole('Accountant');
        $parent = $this->account('1200');

        $created = $this->assertApiSuccess($this->postJson('/api/v1/accounts', [
            'code' => ' 1240 ', 'name' => 'Projectors & AV Equipment', 'type' => 'asset',
            'sub_type' => 'fixed_asset', 'parent_id' => $parent->getKey(), 'description' => 'Classroom projectors',
        ]), 201);
        $created->assertJsonPath('data.code', '1240')
            ->assertJsonPath('data.parent.code', '1200')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.is_active', true);
        $id = $created->json('data.id');

        $this->assertApiError($this->postJson('/api/v1/accounts', ['code' => '1240', 'name' => 'Duplicate', 'type' => 'asset', 'sub_type' => 'fixed_asset']), 422)
            ->assertJsonValidationErrors('code');
        $this->assertApiError($this->postJson('/api/v1/accounts', ['code' => '1250', 'name' => 'No sub type', 'type' => 'asset']), 422)
            ->assertJsonValidationErrors('sub_type');
        $this->assertApiError($this->postJson('/api/v1/accounts', [
            'code' => '1250', 'name' => 'Wrong parent', 'type' => 'asset', 'sub_type' => 'fixed_asset', 'parent_id' => $this->account('2100')->getKey(),
        ]), 422)->assertJsonValidationErrors('parent_id');
        $this->assertApiError($this->postJson('/api/v1/accounts', [
            'code' => '1250', 'name' => 'Mismatched', 'type' => 'asset', 'sub_type' => 'course_income',
        ]), 422)->assertJsonValidationErrors('sub_type');

        $this->assertApiSuccess($this->putJson("/api/v1/accounts/{$id}", [
            'code' => '1240', 'name' => 'Projectors', 'type' => 'asset', 'sub_type' => 'fixed_asset', 'parent_id' => $parent->getKey(), 'is_active' => false,
        ]))->assertJsonPath('data.name', 'Projectors')->assertJsonPath('data.is_active', false);

        $show = $this->assertApiSuccess($this->getJson("/api/v1/accounts/{$id}"));
        $show->assertJsonPath('data.balance', '0.00')->assertJsonPath('data.lines_count', 0);
    }

    public function test_system_accounts_keep_their_structure(): void
    {
        $this->actingAsRole('Accountant');
        $cash = $this->account('1110');

        $this->assertApiSuccess($this->putJson("/api/v1/accounts/{$cash->id}", [
            'code' => '1110', 'name' => 'Cash in Hand - Head Office', 'type' => 'asset', 'sub_type' => 'cash', 'parent_id' => $cash->parent_id,
        ]))->assertJsonPath('data.name', 'Cash in Hand - Head Office');

        $this->assertApiError($this->putJson("/api/v1/accounts/{$cash->id}", [
            'code' => '1111', 'name' => 'Cash', 'type' => 'asset', 'sub_type' => 'cash', 'parent_id' => $cash->parent_id,
        ]), 409)->assertJsonPath('code', 'account_system');

        // A group account keeps its group flag when the form omits it (no sub-type needed).
        $group = $this->account('1100');
        $this->assertApiSuccess($this->putJson("/api/v1/accounts/{$group->id}", [
            'code' => '1100', 'name' => 'Current Assets (Head Office)', 'type' => 'asset', 'parent_id' => $group->parent_id,
        ]))->assertJsonPath('data.name', 'Current Assets (Head Office)')
            ->assertJsonPath('data.is_group', true)
            ->assertJsonPath('data.sub_type', null);

        // Reserved accounts used by automatic postings cannot be deactivated.
        $this->assertApiError($this->putJson("/api/v1/accounts/{$cash->id}", [
            'code' => '1110', 'name' => 'Cash', 'type' => 'asset', 'sub_type' => 'cash', 'parent_id' => $cash->parent_id, 'is_active' => false,
        ]), 422)->assertJsonValidationErrors('is_active');
    }

    public function test_show_returns_the_ledger_balance(): void
    {
        $this->actingAsRole('Manager');
        $this->postManual([['1131', '15000', '0'], ['3100', '0', '15000']]);

        $this->assertApiSuccess($this->getJson('/api/v1/accounts/'.$this->account('1131')->id))
            ->assertJsonPath('data.balance', '15000.00')
            ->assertJsonPath('data.lines_count', 1)
            ->assertJsonPath('data.can.edit', false);
        $this->assertApiSuccess($this->getJson('/api/v1/accounts/'.$this->account('1130')->id))
            ->assertJsonPath('data.balance', '15000.00');
    }

    public function test_delete_is_restricted_to_unused_non_system_accounts(): void
    {
        $unused = Account::factory()->childOf($this->account('5000'))->expense()->create(['code' => '5950']);
        $used = Account::factory()->childOf($this->account('5000'))->expense()->create(['code' => '5960']);
        $mapped = Account::factory()->childOf($this->account('5000'))->expense()->create(['code' => '5970']);
        ExpenseCategory::factory()->create(['account_id' => $mapped->getKey()]);
        $this->postManual([['5960', '100', '0'], ['1110', '0', '100']]);

        $this->actingAsRole('Accountant');
        $this->assertApiError($this->deleteJson("/api/v1/accounts/{$unused->id}"), 403);

        $this->actingAsRole('Administrator');
        $this->assertApiError($this->deleteJson('/api/v1/accounts/'.$this->account('1110')->id), 409)->assertJsonPath('code', 'account_system');
        $this->assertApiError($this->deleteJson('/api/v1/accounts/'.$this->account('5000')->id), 409);
        $this->assertApiError($this->deleteJson("/api/v1/accounts/{$used->id}"), 409)->assertJsonPath('code', 'account_has_lines');
        $this->assertApiError($this->deleteJson("/api/v1/accounts/{$mapped->id}"), 409)->assertJsonPath('code', 'account_in_use');

        $this->assertApiSuccess($this->deleteJson("/api/v1/accounts/{$unused->id}"));
        $this->assertNull(Account::query()->find($unused->id));
        $this->assertApiError($this->getJson("/api/v1/accounts/{$unused->id}"), 404);
    }
}
