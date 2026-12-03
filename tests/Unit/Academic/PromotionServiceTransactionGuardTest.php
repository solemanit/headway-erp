<?php

namespace Tests\Unit\Academic;

use App\Models\Promotion;
use App\Services\Academic\PromotionService;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * consume() and release() must run inside the caller's transaction. This test
 * deliberately does NOT use RefreshDatabase (which wraps every test in a
 * transaction): the guard fires before any query, so no schema is needed.
 */
class PromotionServiceTransactionGuardTest extends TestCase
{
    public function test_consume_outside_a_transaction_is_a_programming_error(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('PromotionService::consume() must be called inside a database transaction.');

        app(PromotionService::class)->consume($this->promotion());
    }

    public function test_release_outside_a_transaction_is_a_programming_error(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('PromotionService::release() must be called inside a database transaction.');

        app(PromotionService::class)->release($this->promotion());
    }

    private function promotion(): Promotion
    {
        return (new Promotion)->forceFill(['id' => 1, 'code' => 'EID25', 'used_count' => 1]);
    }
}
