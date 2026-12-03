<?php

namespace Tests\Unit\Accounting;

use App\Enums\PaymentMethod;
use App\Services\Accounting\AccountResolver;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class AccountResolverTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private AccountResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedChartOfAccounts();
        $this->resolver = app(AccountResolver::class);
    }

    public function test_by_key_resolves_the_configured_system_accounts(): void
    {
        $this->assertSame('1150', $this->resolver->byKey('receivable')->code);
        $this->assertSame('2110', $this->resolver->byKey('payable')->code);
        $this->assertSame('4100', $this->resolver->byKey('course_income')->code);
        $this->assertSame('4900', $this->resolver->byKey('fee_adjustments')->code);
    }

    public function test_by_key_rejects_unknown_keys_and_missing_accounts(): void
    {
        config(['erp.accounts.receivable' => '9999']);
        $this->assertBusinessRule(fn () => $this->resolver->byKey('receivable'), 422, 'system_account_missing');

        $this->expectException(InvalidArgumentException::class);
        $this->resolver->byKey('no_such_role');
    }

    public function test_payment_methods_map_through_the_setting(): void
    {
        $this->assertSame('1110', $this->resolver->forPaymentMethod(PaymentMethod::Cash)->code);
        $this->assertSame('1121', $this->resolver->forPaymentMethod(PaymentMethod::Bkash)->code);
        $this->assertSame('1122', $this->resolver->forPaymentMethod(PaymentMethod::Nagad)->code);
        $this->assertSame('1131', $this->resolver->forPaymentMethod(PaymentMethod::BankTransfer)->code);
        $this->assertSame('1132', $this->resolver->forPaymentMethod(PaymentMethod::Card)->code);
    }

    public function test_payment_method_mapping_is_validated(): void
    {
        $this->mapBkashTo('');
        $this->assertBusinessRule(fn () => $this->resolver->forPaymentMethod(PaymentMethod::Bkash), 422, 'payment_method_account_missing');

        $this->mapBkashTo('9999');
        $this->assertBusinessRule(fn () => $this->resolver->forPaymentMethod(PaymentMethod::Bkash), 422, 'payment_method_account_invalid');

        $this->mapBkashTo('1120'); // group account
        $this->assertBusinessRule(fn () => $this->resolver->forPaymentMethod(PaymentMethod::Bkash), 422, 'payment_account_invalid');

        $this->mapBkashTo('4100'); // not cash-like
        $exception = $this->assertBusinessRule(fn () => $this->resolver->forPaymentMethod(PaymentMethod::Bkash), 422, 'payment_account_invalid');
        $this->assertArrayHasKey('payment_method', $exception->errors());

        $this->mapBkashTo('1121');
        $this->account('1121')->update(['is_active' => false]);
        $this->assertBusinessRule(fn () => $this->resolver->forPaymentMethod(PaymentMethod::Bkash), 422, 'payment_account_invalid');
    }

    public function test_reserved_codes_cover_system_roles_and_payment_mappings(): void
    {
        $codes = $this->resolver->reservedCodes();

        foreach (['1110', '1121', '1122', '1131', '1132', '1150', '2110', '2120', '4100', '4300', '4900'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertSame(count($codes), count(array_unique($codes)));
    }

    private function mapBkashTo(string $code): void
    {
        $mapping = (array) setting('payment_method_accounts');
        $mapping['bkash'] = $code;
        app(SettingsService::class)->set('payment_method_accounts', $mapping);
    }
}
