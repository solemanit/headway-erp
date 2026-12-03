<?php

namespace Tests\Unit\Academic;

use App\Enums\DiscountType;
use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\Promotion;
use App\Services\Academic\PromotionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PromotionServiceTest extends TestCase
{
    use RefreshDatabase;

    private PromotionService $promotions;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->promotions = app(PromotionService::class);
        $this->course = Course::factory()->create([
            'code' => 'WEB-101',
            'regular_fee' => '25000.00',
            'is_discount_eligible' => true,
        ]);
    }

    // ---------------------------------------------------------------- validateFor()

    public function test_validate_for_returns_the_promotion_and_normalises_the_code(): void
    {
        $promotion = $this->promotion(['code' => 'WINTER25']);

        $found = $this->promotions->validateFor('  winter25 ', $this->course, $this->day('2026-12-15'));

        $this->assertTrue($found->is($promotion));
    }

    public function test_validity_window_is_inclusive_of_both_boundary_days(): void
    {
        $promotion = $this->promotion(['code' => 'EDGE', 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-31']);

        $this->assertTrue($this->promotions->validateFor('EDGE', $this->course, $this->day('2026-12-01'))->is($promotion));
        $this->assertTrue($this->promotions->validateFor('EDGE', $this->course, $this->day('2026-12-31 23:59'))->is($promotion));
    }

    public function test_open_ended_unlimited_promotions_are_valid(): void
    {
        $promotion = $this->promotion(['code' => 'ALWAYS', 'starts_at' => null, 'ends_at' => null, 'max_uses' => null, 'used_count' => 999]);

        $this->assertTrue($this->promotions->validateFor('ALWAYS', $this->course, $this->day('2030-01-01'))->is($promotion));
    }

    public function test_course_specific_promotion_applies_to_its_own_course(): void
    {
        $promotion = $this->promotion(['code' => 'WEBONLY', 'course_id' => $this->course->id]);

        $this->assertTrue($this->promotions->validateFor('WEBONLY', $this->course, $this->day('2026-12-15'))->is($promotion));
    }

    public function test_unknown_code_is_rejected(): void
    {
        $this->assertRejected(
            fn () => $this->promotions->validateFor('nope', $this->course, $this->day('2026-12-15')),
            PromotionService::UNKNOWN,
            'The promotion code "NOPE" does not exist.',
        );
    }

    public function test_blank_code_is_rejected_as_unknown(): void
    {
        $this->assertRejected(
            fn () => $this->promotions->validateFor('   ', $this->course, $this->day('2026-12-15')),
            PromotionService::UNKNOWN,
            'The promotion code "" does not exist.',
        );
    }

    public function test_soft_deleted_promotion_is_unknown(): void
    {
        $this->promotion(['code' => 'GONE'])->delete();

        $this->assertRejected(
            fn () => $this->promotions->validateFor('GONE', $this->course, $this->day('2026-12-15')),
            PromotionService::UNKNOWN,
            'The promotion code "GONE" does not exist.',
        );
    }

    public function test_inactive_promotion_is_rejected(): void
    {
        $this->promotion(['code' => 'PAUSED', 'is_active' => false]);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('PAUSED', $this->course, $this->day('2026-12-15')),
            PromotionService::INACTIVE,
            'The promotion code PAUSED is not active.',
        );
    }

    public function test_promotion_that_has_not_started_is_rejected(): void
    {
        $this->promotion(['code' => 'SOON', 'starts_at' => '2026-12-10', 'ends_at' => '2026-12-31']);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('SOON', $this->course, $this->day('2026-12-09')),
            PromotionService::NOT_STARTED,
            'The promotion code SOON is valid from 10 Dec 2026.',
        );
    }

    public function test_expired_promotion_is_rejected(): void
    {
        $this->promotion(['code' => 'OLD', 'starts_at' => '2026-11-01', 'ends_at' => '2026-11-30']);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('OLD', $this->course, $this->day('2026-12-01')),
            PromotionService::EXPIRED,
            'The promotion code OLD expired on 30 Nov 2026.',
        );
    }

    public function test_promotion_without_remaining_uses_is_rejected(): void
    {
        $this->promotion(['code' => 'FULL', 'max_uses' => 5, 'used_count' => 5]);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('FULL', $this->course, $this->day('2026-12-15')),
            PromotionService::USAGE_LIMIT_REACHED,
            'The promotion code FULL has reached its usage limit.',
        );
    }

    public function test_promotion_for_another_course_is_rejected(): void
    {
        $other = Course::factory()->create(['code' => 'GD-201']);
        $this->promotion(['code' => 'GDONLY', 'course_id' => $other->id]);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('GDONLY', $this->course, $this->day('2026-12-15')),
            PromotionService::NOT_APPLICABLE,
            'The promotion code GDONLY does not apply to WEB-101.',
        );
    }

    public function test_course_that_is_not_discount_eligible_is_rejected(): void
    {
        $this->course->update(['is_discount_eligible' => false]);
        $this->promotion(['code' => 'ANY']);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('ANY', $this->course, $this->day('2026-12-15')),
            PromotionService::COURSE_NOT_ELIGIBLE,
            'The course WEB-101 is not eligible for promotional discounts.',
        );
    }

    public function test_checks_run_in_the_documented_order(): void
    {
        // Inactive, expired, exhausted and for another course at once: "inactive" wins.
        $other = Course::factory()->create(['code' => 'GD-201']);
        $this->promotion([
            'code' => 'BROKEN',
            'is_active' => false,
            'starts_at' => '2026-01-01',
            'ends_at' => '2026-01-31',
            'max_uses' => 1,
            'used_count' => 1,
            'course_id' => $other->id,
        ]);

        $this->assertRejected(
            fn () => $this->promotions->validateFor('BROKEN', $this->course, $this->day('2026-12-15')),
            PromotionService::INACTIVE,
            'The promotion code BROKEN is not active.',
        );
    }

    public function test_validate_for_defaults_to_today(): void
    {
        $this->promotion(['code' => 'DEC', 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-15']);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 18:00'));
        $this->assertSame('DEC', $this->promotions->validateFor('DEC', $this->course)->code);

        $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00'));
        $this->assertRejected(
            fn () => $this->promotions->validateFor('DEC', $this->course),
            PromotionService::EXPIRED,
            'The promotion code DEC expired on 15 Dec 2026.',
        );
    }

    // ---------------------------------------------------------------- check()

    public function test_check_returns_the_discount_breakdown_for_a_valid_code(): void
    {
        $this->promotion(['code' => 'TEN', 'discount_type' => DiscountType::Percentage, 'discount_value' => '10.00']);

        $result = $this->promotions->check('ten', $this->course, $this->day('2026-12-15'));

        $this->assertTrue($result['valid']);
        $this->assertNull($result['reason']);
        $this->assertNull($result['reason_code']);
        $this->assertSame('TEN', $result['promotion']?->code);
        $this->assertSame('25000.00', $result['regular_fee']);
        $this->assertSame('2500.00', $result['discount_amount']);
        $this->assertSame('22500.00', $result['final_fee']);
    }

    public function test_check_explains_why_a_code_is_invalid_without_throwing(): void
    {
        $result = $this->promotions->check('NOPE', $this->course, $this->day('2026-12-15'));

        $this->assertSame([
            'valid' => false,
            'reason' => 'The promotion code "NOPE" does not exist.',
            'reason_code' => PromotionService::UNKNOWN,
            'promotion' => null,
            'regular_fee' => '25000.00',
            'discount_amount' => null,
            'final_fee' => null,
        ], $result);
    }

    // ---------------------------------------------------------------- calculateDiscount()

    /** @return array<string, array{DiscountType, string, string, string}> */
    public static function discounts(): array
    {
        return [
            'percentage' => [DiscountType::Percentage, '10.00', '25000.00', '2500.00'],
            'fractional percentage' => [DiscountType::Percentage, '12.50', '1000.00', '125.00'],
            'percentage rounds half away from zero' => [DiscountType::Percentage, '15.00', '999.99', '150.00'],
            'percentage of an odd fee' => [DiscountType::Percentage, '7.50', '18333.00', '1374.98'],
            'hundred percent is the whole fee' => [DiscountType::Percentage, '100.00', '25000.00', '25000.00'],
            'percentage above 100 is capped at the fee' => [DiscountType::Percentage, '150.00', '25000.00', '25000.00'],
            'fixed below the fee' => [DiscountType::Fixed, '1500.00', '25000.00', '1500.00'],
            'fixed equal to the fee' => [DiscountType::Fixed, '25000.00', '25000.00', '25000.00'],
            'fixed above the fee is capped at the fee' => [DiscountType::Fixed, '30000.00', '25000.00', '25000.00'],
            'zero fee' => [DiscountType::Fixed, '500.00', '0.00', '0.00'],
            'zero fee with percentage' => [DiscountType::Percentage, '10.00', '0', '0.00'],
            'negative fee is treated as zero' => [DiscountType::Fixed, '500.00', '-100.00', '0.00'],
        ];
    }

    #[DataProvider('discounts')]
    public function test_calculate_discount(DiscountType $type, string $value, string $fee, string $expected): void
    {
        $promotion = Promotion::factory()->make(['discount_type' => $type, 'discount_value' => $value]);

        $this->assertSame($expected, $this->promotions->calculateDiscount($promotion, $fee));
    }

    // ---------------------------------------------------------------- consume()

    public function test_consume_increments_the_usage_count_and_syncs_the_model(): void
    {
        $promotion = $this->promotion(['max_uses' => 10, 'used_count' => 3]);

        DB::transaction(fn () => $this->promotions->consume($promotion));

        $this->assertSame(4, $promotion->used_count);
        $this->assertFalse($promotion->isDirty('used_count'));
        $this->assertSame(4, $promotion->fresh()->used_count);
    }

    public function test_consume_takes_the_last_available_use(): void
    {
        $promotion = $this->promotion(['max_uses' => 2, 'used_count' => 1]);

        DB::transaction(fn () => $this->promotions->consume($promotion));

        $this->assertSame(2, $promotion->fresh()->used_count);
        $this->assertFalse($promotion->fresh()->hasRemainingUses());
    }

    public function test_consume_rejects_a_promotion_without_remaining_uses(): void
    {
        $promotion = $this->promotion(['code' => 'FULL', 'max_uses' => 2, 'used_count' => 2]);

        $this->assertRejected(
            fn () => DB::transaction(fn () => $this->promotions->consume($promotion)),
            PromotionService::USAGE_LIMIT_REACHED,
            'The promotion code FULL has reached its usage limit.',
        );
        $this->assertSame(2, $promotion->fresh()->used_count);
    }

    public function test_consume_rechecks_the_limit_against_the_locked_row_not_the_stale_model(): void
    {
        $promotion = $this->promotion(['code' => 'RACE', 'max_uses' => 5, 'used_count' => 4]);

        // Another enrollment took the last use after $promotion was loaded.
        Promotion::query()->whereKey($promotion->id)->update(['used_count' => 5]);

        $this->assertRejected(
            fn () => DB::transaction(fn () => $this->promotions->consume($promotion)),
            PromotionService::USAGE_LIMIT_REACHED,
            'The promotion code RACE has reached its usage limit.',
        );
        $this->assertSame(5, $promotion->fresh()->used_count);
    }

    public function test_consume_rejects_a_promotion_deleted_in_the_meantime(): void
    {
        $promotion = $this->promotion(['code' => 'GONE']);
        Promotion::query()->whereKey($promotion->id)->first()->delete();

        $this->assertRejected(
            fn () => DB::transaction(fn () => $this->promotions->consume($promotion)),
            PromotionService::UNKNOWN,
            'The promotion code GONE is no longer available.',
        );
        $this->assertSame(0, Promotion::withTrashed()->find($promotion->id)->used_count);
    }

    public function test_consume_is_rolled_back_with_the_callers_transaction(): void
    {
        $promotion = $this->promotion(['used_count' => 0]);

        try {
            DB::transaction(function () use ($promotion): void {
                $this->promotions->consume($promotion);

                throw new RuntimeException('Enrollment failed.');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, $promotion->fresh()->used_count);
    }

    // ---------------------------------------------------------------- release()

    public function test_release_decrements_the_usage_count_and_syncs_the_model(): void
    {
        $promotion = $this->promotion(['max_uses' => 10, 'used_count' => 3]);

        DB::transaction(fn () => $this->promotions->release($promotion));

        $this->assertSame(2, $promotion->used_count);
        $this->assertFalse($promotion->isDirty('used_count'));
        $this->assertSame(2, $promotion->fresh()->used_count);
    }

    public function test_release_is_a_no_op_at_zero(): void
    {
        $promotion = $this->promotion(['used_count' => 0]);
        $updatedAt = $promotion->updated_at;
        $this->travel(5)->minutes();

        DB::transaction(fn () => $this->promotions->release($promotion));

        $fresh = $promotion->fresh();
        $this->assertSame(0, $promotion->used_count);
        $this->assertSame(0, $fresh->used_count);
        $this->assertTrue($fresh->updated_at->equalTo($updatedAt), 'The row must not be written at 0.');
    }

    public function test_release_works_from_the_locked_row_not_the_stale_model(): void
    {
        $promotion = $this->promotion(['used_count' => 5]);
        Promotion::query()->whereKey($promotion->id)->update(['used_count' => 1]);

        DB::transaction(fn () => $this->promotions->release($promotion));

        $this->assertSame(0, $promotion->used_count);
        $this->assertSame(0, $promotion->fresh()->used_count);
    }

    public function test_release_works_on_a_soft_deleted_promotion(): void
    {
        $promotion = $this->promotion(['used_count' => 2]);
        $promotion->delete();

        DB::transaction(fn () => $this->promotions->release($promotion));

        $row = Promotion::withTrashed()->find($promotion->id);
        $this->assertSame(1, $promotion->used_count);
        $this->assertSame(1, $row->used_count);
        $this->assertTrue($row->trashed());
    }

    public function test_release_ignores_a_promotion_that_no_longer_exists(): void
    {
        $promotion = $this->promotion(['used_count' => 2]);
        Promotion::query()->whereKey($promotion->id)->forceDelete();

        DB::transaction(fn () => $this->promotions->release($promotion));

        $this->assertSame(2, $promotion->used_count);
        $this->assertNull(Promotion::withTrashed()->find($promotion->id));
    }

    public function test_release_frees_a_use_taken_by_consume(): void
    {
        $promotion = $this->promotion(['code' => 'ONCE', 'max_uses' => 1, 'used_count' => 0]);
        $day = $this->day('2026-12-15');

        DB::transaction(fn () => $this->promotions->consume($promotion));
        $this->assertSame(1, $promotion->fresh()->used_count);
        $this->assertRejected(
            fn () => $this->promotions->validateFor('ONCE', $this->course, $day),
            PromotionService::USAGE_LIMIT_REACHED,
            'The promotion code ONCE has reached its usage limit.',
        );

        DB::transaction(fn () => $this->promotions->release($promotion));

        $this->assertSame(0, $promotion->fresh()->used_count);
        $this->assertTrue($this->promotions->validateFor('ONCE', $this->course, $day)->is($promotion));
    }

    public function test_release_is_rolled_back_with_the_callers_transaction(): void
    {
        $promotion = $this->promotion(['used_count' => 3]);

        try {
            DB::transaction(function () use ($promotion): void {
                $this->promotions->release($promotion);

                throw new RuntimeException('Rejection failed.');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(3, $promotion->fresh()->used_count);
    }

    // ---------------------------------------------------------------- normalizeCode()

    public function test_normalize_code_trims_and_uppercases(): void
    {
        $this->assertSame('EID-25', PromotionService::normalizeCode("  eid-25\t"));
        $this->assertSame('', PromotionService::normalizeCode('   '));
    }

    // ---------------------------------------------------------------- helpers

    /** @param  array<string, mixed>  $attributes */
    private function promotion(array $attributes = []): Promotion
    {
        return Promotion::factory()->create(array_merge([
            'discount_type' => DiscountType::Percentage,
            'discount_value' => '10.00',
            'course_id' => null,
            'starts_at' => '2026-12-01',
            'ends_at' => '2026-12-31',
            'max_uses' => null,
            'used_count' => 0,
            'is_active' => true,
        ], $attributes));
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    private function assertRejected(callable $callback, string $errorCode, string $message): void
    {
        try {
            $callback();
        } catch (BusinessRuleException $e) {
            $this->assertSame(422, $e->status());
            $this->assertSame($errorCode, $e->errorCode());
            $this->assertSame($message, $e->getMessage());
            $this->assertSame(['promotion_code' => [$message]], $e->errors());

            return;
        }

        $this->fail("Expected a BusinessRuleException with code [{$errorCode}].");
    }
}
