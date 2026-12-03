<?php

namespace App\Services\Academic;

use App\Enums\DiscountType;
use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\Promotion;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Promotional discount codes (promotions.*).
 *
 * Public API for the Enrollment module (docs/ARCHITECTURE.md §7.1):
 *   validateFor($code, $course, $date)  → the applicable Promotion, or a 422
 *                                          BusinessRuleException explaining why not;
 *   calculateDiscount($promotion, $fee) → discount amount (Money string, ≤ fee);
 *   consume($promotion)                 → increments used_count under a row lock;
 *                                          call it inside the enrollment transaction;
 *   release($promotion)                 → gives one use back (never below 0) under a
 *                                          row lock; call it inside the caller's transaction.
 */
class PromotionService
{
    /** Error codes thrown by validateFor() / consume() (BusinessRuleException::errorCode()). */
    public const string UNKNOWN = 'promotion_unknown';

    public const string INACTIVE = 'promotion_inactive';

    public const string NOT_STARTED = 'promotion_not_started';

    public const string EXPIRED = 'promotion_expired';

    public const string USAGE_LIMIT_REACHED = 'promotion_usage_limit_reached';

    public const string NOT_APPLICABLE = 'promotion_not_applicable';

    public const string COURSE_NOT_ELIGIBLE = 'course_not_discount_eligible';

    /** @return LengthAwarePaginator<int, Promotion> */
    public function paginate(Request $request, ?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(Promotion::query()->with('course:id,code,name,regular_fee,is_discount_eligible'), $request)
            ->allowedFilters(
                AllowedFilter::callback('is_active', function (Builder $query, mixed $value): void {
                    $query->where('is_active', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
                AllowedFilter::exact('course_id'),
                AllowedFilter::callback('valid_on', function (Builder $query, mixed $value): void {
                    /** @var Builder<Promotion> $query */
                    $query->available(CarbonImmutable::parse((string) $value));
                }),
            )
            ->allowedSorts('code', 'name', 'discount_value', 'starts_at', 'ends_at', 'used_count', 'created_at')
            ->defaultSort('-created_at', '-id')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data  validated attributes (see PromotionRequest::promotionData())
     */
    public function create(array $data): Promotion
    {
        $promotion = DB::transaction(fn (): Promotion => Promotion::create($data), 3);

        return $promotion->load('course:id,code,name,regular_fee,is_discount_eligible');
    }

    /**
     * @param  array<string, mixed>  $data  validated attributes (see PromotionRequest::promotionData())
     */
    public function update(Promotion $promotion, array $data): Promotion
    {
        DB::transaction(function () use ($promotion, $data): void {
            /** @var Promotion $locked */
            $locked = Promotion::query()->whereKey($promotion->getKey())->lockForUpdate()->firstOrFail();

            if ($data['max_uses'] !== null && $data['max_uses'] < $locked->used_count) {
                throw new BusinessRuleException(
                    "The maximum uses cannot be lower than the {$locked->used_count} times this promotion has already been used.",
                    422,
                    ['max_uses' => ["The maximum uses must be at least {$locked->used_count}."]],
                );
            }

            $locked->fill($data)->save();
        }, 3);

        return $promotion->refresh()->load('course:id,code,name,regular_fee,is_discount_eligible');
    }

    /** Soft delete; a promotion that has been used can only be deactivated. */
    public function delete(Promotion $promotion): void
    {
        DB::transaction(function () use ($promotion): void {
            /** @var Promotion $locked */
            $locked = Promotion::query()->whereKey($promotion->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->used_count > 0 || $locked->enrollments()->exists()) {
                throw new BusinessRuleException(
                    'This promotion has already been used and cannot be deleted. Deactivate it instead.',
                    409,
                    [],
                    'promotion_in_use',
                );
            }

            $locked->delete();
        });
    }

    /**
     * The promotion behind $code if it can be applied to $course on $date
     * (default today). Checks, in order: the code exists, is active, has
     * started, has not expired, has uses left, applies to the course
     * (course-specific or course-agnostic) and the course is discount-eligible.
     *
     * @throws BusinessRuleException 422 with errors.promotion_code and one of the error codes above
     */
    public function validateFor(string $code, Course $course, ?CarbonInterface $date = null): Promotion
    {
        $code = self::normalizeCode($code);
        $day = ($date ?? now())->toDateString();

        $promotion = $code === '' ? null : Promotion::query()->where('code', $code)->first();

        if ($promotion === null) {
            $this->reject("The promotion code \"{$code}\" does not exist.", self::UNKNOWN);
        }

        if (! $promotion->is_active) {
            $this->reject("The promotion code {$promotion->code} is not active.", self::INACTIVE);
        }

        if ($promotion->starts_at !== null && $promotion->starts_at->toDateString() > $day) {
            $this->reject("The promotion code {$promotion->code} is valid from {$this->displayDate($promotion->starts_at)}.", self::NOT_STARTED);
        }

        if ($promotion->ends_at !== null && $promotion->ends_at->toDateString() < $day) {
            $this->reject("The promotion code {$promotion->code} expired on {$this->displayDate($promotion->ends_at)}.", self::EXPIRED);
        }

        if (! $promotion->hasRemainingUses()) {
            $this->reject("The promotion code {$promotion->code} has reached its usage limit.", self::USAGE_LIMIT_REACHED);
        }

        if ($promotion->course_id !== null && (int) $promotion->course_id !== (int) $course->getKey()) {
            $this->reject("The promotion code {$promotion->code} does not apply to {$course->code}.", self::NOT_APPLICABLE);
        }

        if (! $course->is_discount_eligible) {
            $this->reject("The course {$course->code} is not eligible for promotional discounts.", self::COURSE_NOT_ELIGIBLE);
        }

        return $promotion;
    }

    /**
     * Non-throwing variant of validateFor() for the validate endpoint:
     * {valid, reason, reason_code, promotion, regular_fee, discount_amount, final_fee}.
     * Amounts are null when the code is not valid.
     *
     * @return array{valid: bool, reason: string|null, reason_code: string|null, promotion: Promotion|null, regular_fee: string, discount_amount: string|null, final_fee: string|null}
     */
    public function check(string $code, Course $course, ?CarbonInterface $date = null): array
    {
        $regularFee = Money::of($course->regular_fee);

        try {
            $promotion = $this->validateFor($code, $course, $date);
        } catch (BusinessRuleException $e) {
            return [
                'valid' => false,
                'reason' => $e->getMessage(),
                'reason_code' => $e->errorCode(),
                'promotion' => null,
                'regular_fee' => $regularFee,
                'discount_amount' => null,
                'final_fee' => null,
            ];
        }

        $discount = $this->calculateDiscount($promotion, $regularFee);

        return [
            'valid' => true,
            'reason' => null,
            'reason_code' => null,
            'promotion' => $promotion->loadMissing('course:id,code,name,regular_fee,is_discount_eligible'),
            'regular_fee' => $regularFee,
            'discount_amount' => $discount,
            'final_fee' => Money::sub($regularFee, $discount),
        ];
    }

    /**
     * Discount of the promotion on a regular fee: percentage → Money::percent(fee, value);
     * fixed → the value. Never more than the fee and never negative.
     */
    public function calculateDiscount(Promotion $promotion, string $regularFee): string
    {
        $fee = Money::max($regularFee, '0');

        $discount = match ($promotion->discount_type) {
            DiscountType::Percentage => Money::percent($fee, Money::min($promotion->discount_value, '100')),
            DiscountType::Fixed => Money::of($promotion->discount_value),
            DiscountType::None => Money::zero(),
        };

        return Money::max(Money::min($discount, $fee), '0');
    }

    /**
     * Records one use of the promotion. Must run inside the caller's database
     * transaction: the promotion row is locked, the usage limit re-checked and
     * used_count incremented. $promotion is refreshed with the new count.
     *
     * @throws BusinessRuleException 422 when the promotion was deleted or has no uses left
     */
    public function consume(Promotion $promotion): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('PromotionService::consume() must be called inside a database transaction.');
        }

        /** @var Promotion|null $locked */
        $locked = Promotion::query()->whereKey($promotion->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            $this->reject("The promotion code {$promotion->code} is no longer available.", self::UNKNOWN);
        }

        if (! $locked->hasRemainingUses()) {
            $this->reject("The promotion code {$locked->code} has reached its usage limit.", self::USAGE_LIMIT_REACHED);
        }

        $locked->forceFill(['used_count' => $locked->used_count + 1])->save();

        $promotion->forceFill(['used_count' => $locked->used_count])->syncOriginalAttribute('used_count');
    }

    /**
     * Gives back one use of the promotion (e.g. an enrollment awaiting discount
     * approval was rejected, or cancelled before it was ever activated). Must
     * run inside the caller's database transaction: the promotion row — even a
     * soft-deleted one — is locked and used_count decremented, never below 0
     * (a no-op at 0). $promotion is refreshed with the new count.
     */
    public function release(Promotion $promotion): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('PromotionService::release() must be called inside a database transaction.');
        }

        /** @var Promotion|null $locked */
        $locked = Promotion::withTrashed()->whereKey($promotion->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            return;
        }

        if ($locked->used_count > 0) {
            $locked->forceFill(['used_count' => $locked->used_count - 1])->save();
        }

        $promotion->forceFill(['used_count' => $locked->used_count])->syncOriginalAttribute('used_count');
    }

    public static function normalizeCode(string $code): string
    {
        return Str::upper(trim($code));
    }

    private function reject(string $message, string $code): never
    {
        throw new BusinessRuleException($message, 422, ['promotion_code' => [$message]], $code);
    }

    private function displayDate(CarbonInterface $date): string
    {
        return $date->format((string) setting('date_format', 'd M Y'));
    }
}
