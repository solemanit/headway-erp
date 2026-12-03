<?php

namespace App\Services\Accounting;

use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use InvalidArgumentException;

/**
 * Resolves the ledger accounts used by automatic postings.
 *
 *  - byKey('receivable') → the system account whose code is configured in
 *    config('erp.accounts') (e.g. 1150 Accounts Receivable - Students);
 *  - forPaymentMethod(PaymentMethod::Bkash) → the deposit / payment account
 *    mapped in the `payment_method_accounts` setting (e.g. 1121 bKash Account).
 *
 * Every resolved account is validated: it must exist and, for payment methods,
 * be active, a posting (non-group) account and cash-like (cash, bank or mobile
 * wallet). Violations raise BusinessRuleException (422) with an actionable
 * message, never a silent fallback.
 */
class AccountResolver
{
    /** The deposit / payment account mapped to a payment method. */
    public function forPaymentMethod(PaymentMethod $method): Account
    {
        $mapping = setting('payment_method_accounts', []);
        $code = is_array($mapping) ? ($mapping[$method->value] ?? null) : null;

        if (! is_scalar($code) || trim((string) $code) === '') {
            throw new BusinessRuleException(
                "No ledger account is mapped to the {$method->label()} payment method. Update the payment method accounts in the finance settings.",
                422,
                ['payment_method' => ["No ledger account is mapped to {$method->label()}."]],
                'payment_method_account_missing',
            );
        }

        $code = trim((string) $code);
        $account = Account::query()->where('code', $code)->first();

        if ($account === null) {
            throw new BusinessRuleException(
                "The account {$code} mapped to the {$method->label()} payment method does not exist.",
                422,
                ['payment_method' => ["The account {$code} mapped to {$method->label()} does not exist."]],
                'payment_method_account_invalid',
            );
        }

        return $this->assertCashAccount($account, "the {$method->label()} payment method", 'payment_method');
    }

    /**
     * Validates that an account can receive or pay out money (active, non-group,
     * cash / bank / mobile wallet).
     *
     * @param  string  $context  human description used in the error message, e.g. "the bKash payment method"
     * @param  string  $field  error key used in the 422 payload
     */
    public function assertCashAccount(Account $account, string $context = 'this transaction', string $field = 'account_id'): Account
    {
        $label = "{$account->code} · {$account->name}";

        $problem = match (true) {
            $account->is_group => 'is a group account and cannot be posted to',
            ! $account->is_active => 'is inactive',
            ! $account->isCashLike() => 'is not a cash, bank or mobile wallet account',
            default => null,
        };

        if ($problem !== null) {
            throw new BusinessRuleException(
                "The account {$label} used for {$context} {$problem}.",
                422,
                [$field => ["The account {$label} {$problem}."]],
                'payment_account_invalid',
            );
        }

        return $account;
    }

    /**
     * A system account by its configured role, e.g. byKey('receivable') → 1150.
     *
     * @throws InvalidArgumentException for an unknown key (programming error)
     * @throws BusinessRuleException when the configured account is missing from the chart of accounts
     */
    public function byKey(string $key): Account
    {
        $code = config("erp.accounts.{$key}");
        if (! is_scalar($code) || (string) $code === '') {
            throw new InvalidArgumentException("Unknown system account key [{$key}].");
        }

        $account = Account::query()->where('code', (string) $code)->first();
        if ($account === null) {
            throw new BusinessRuleException(
                "The system account {$code} ({$key}) is missing from the chart of accounts.",
                422,
                [],
                'system_account_missing',
            );
        }

        return $account;
    }

    /**
     * Account codes that automatic postings depend on: config('erp.accounts')
     * plus the payment-method mapping.
     *
     * @return list<string>
     */
    public function reservedCodes(): array
    {
        $codes = array_map('strval', array_values((array) config('erp.accounts', [])));
        $mapping = setting('payment_method_accounts', []);
        if (is_array($mapping)) {
            foreach ($mapping as $code) {
                if (is_scalar($code) && (string) $code !== '') {
                    $codes[] = (string) $code;
                }
            }
        }

        return array_values(array_unique($codes));
    }
}
