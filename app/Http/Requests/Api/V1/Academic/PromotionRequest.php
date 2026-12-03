<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\DiscountType;
use App\Http\Requests\Api\V1\Academic\Concerns\NormalizesBooleanInput;
use App\Models\Course;
use App\Models\Promotion;
use App\Services\Academic\PromotionService;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules for creating and updating a promotion. The code is normalized
 * to upper case; a percentage discount is 0 < value ≤ 100, a fixed discount
 * is > 0; a null course_id makes the promotion apply to every discount-eligible
 * course.
 */
abstract class PromotionRequest extends FormRequest
{
    use NormalizesBooleanInput;

    public const string CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]*$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('code'))) {
            $merge['code'] = PromotionService::normalizeCode($this->input('code'));
        }
        if (is_string($this->input('name'))) {
            $merge['name'] = preg_replace('/\s+/u', ' ', trim($this->input('name')));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }

        $this->normalizeBooleans(['is_active']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $promotion = $this->promotion();
        $percentage = $this->input('discount_type') === DiscountType::Percentage->value;

        return [
            // Soft-deleted promotions keep their code (the database index is unique across all rows).
            'code' => ['required', 'string', 'max:30', 'regex:'.self::CODE_PATTERN, Rule::unique('promotions', 'code')->ignore($promotion?->getKey())],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)->only([DiscountType::Fixed, DiscountType::Percentage])],
            'discount_value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', $percentage ? 'max:100' : 'max:9999999999999.99'],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at'), $this->discountEligibleCourse()],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', ...($this->filled('starts_at') ? ['after_or_equal:starts_at'] : [])],
            'max_uses' => ['nullable', 'integer', 'min:'.max(1, $promotion->used_count ?? 0), 'max:4294967295'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $used = $this->promotion()->used_count ?? 0;

        return [
            'code.regex' => 'The promotion code may only contain letters, digits, hyphens and underscores.',
            'code.unique' => 'This promotion code is already in use.',
            'discount_type.enum' => 'The discount type must be fixed or percentage.',
            'discount_value.gt' => 'The discount value must be greater than 0.',
            'discount_value.max' => $this->input('discount_type') === DiscountType::Percentage->value
                ? 'A percentage discount cannot exceed 100%.'
                : 'The discount value is too large.',
            'course_id.exists' => 'The selected course does not exist.',
            'ends_at.after_or_equal' => 'The end date must be on or after the start date.',
            'max_uses.min' => $used > 0
                ? "The maximum uses cannot be lower than the {$used} times this promotion has already been used."
                : 'The maximum uses must be at least 1.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'course_id' => 'course',
            'starts_at' => 'start date',
            'ends_at' => 'end date',
            'max_uses' => 'maximum uses',
        ];
    }

    /**
     * @return array{code: string, name: string, description: string|null, discount_type: string, discount_value: string, course_id: int|null, starts_at: string|null, ends_at: string|null, max_uses: int|null, is_active: bool}
     */
    public function promotionData(): array
    {
        $description = trim($this->string('description')->toString());

        return [
            'code' => $this->string('code')->toString(),
            'name' => $this->string('name')->toString(),
            'description' => $description === '' ? null : $description,
            'discount_type' => $this->string('discount_type')->toString(),
            'discount_value' => Money::of($this->string('discount_value')->toString()),
            'course_id' => $this->filled('course_id') ? $this->integer('course_id') : null,
            'starts_at' => $this->filled('starts_at') ? $this->string('starts_at')->toString() : null,
            'ends_at' => $this->filled('ends_at') ? $this->string('ends_at')->toString() : null,
            'max_uses' => $this->filled('max_uses') ? $this->integer('max_uses') : null,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : ($this->promotion()->is_active ?? true),
        ];
    }

    /** The promotion being updated, or null when creating. */
    protected function promotion(): ?Promotion
    {
        $promotion = $this->route('promotion');

        return $promotion instanceof Promotion ? $promotion : null;
    }

    /** A promotion can only target a discount-eligible course (an unchanged course is accepted on update). */
    private function discountEligibleCourse(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_numeric($value)) {
                return;
            }

            $promotion = $this->promotion();
            if ($promotion !== null && (int) $promotion->course_id === (int) $value) {
                return;
            }

            $eligible = Course::query()->whereKey((int) $value)->value('is_discount_eligible');
            if ($eligible !== null && ! (bool) $eligible) {
                $fail('The selected course is not eligible for discounts.');
            }
        };
    }
}
