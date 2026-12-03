<?php

namespace Database\Factories;

use App\Enums\DiscountType;
use App\Models\Course;
use App\Models\Promotion;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Active, currently valid, course-agnostic promotion by default.
 *
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /** @var list<array{0: string, 1: string}> code stem, name */
    private const array CAMPAIGNS = [
        ['EID', 'Eid-ul-Fitr Special Discount'], ['EIDADHA', 'Eid-ul-Adha Offer'], ['BOISHAKH', 'Pohela Boishakh Offer'],
        ['VICTORY', 'Victory Day Offer'], ['WINTER', 'Winter Admission Offer'], ['EARLYBIRD', 'Early Bird Discount'],
        ['NEWYEAR', 'New Year Admission Offer'], ['FRIEND', 'Refer a Friend Discount'], ['PUJA', 'Durga Puja Special Offer'],
    ];

    public function definition(): array
    {
        [$stem, $name] = fake()->randomElement(self::CAMPAIGNS);
        $percentage = fake()->boolean(70);

        return [
            'code' => $stem.fake()->unique()->numberBetween(10, 99999),
            'name' => $name,
            'description' => "{$name} for new admissions.",
            'discount_type' => $percentage ? DiscountType::Percentage : DiscountType::Fixed,
            'discount_value' => $percentage
                ? Money::of(fake()->randomElement([5, 10, 15, 20]))
                : Money::of(fake()->randomElement([500, 1000, 1500, 2000, 3000])),
            'course_id' => null,
            'starts_at' => now()->subDays(fake()->numberBetween(1, 15))->toDateString(),
            'ends_at' => now()->addDays(fake()->numberBetween(15, 60))->toDateString(),
            'max_uses' => fake()->randomElement([null, 50, 100, 200]),
            'used_count' => 0,
            'is_active' => true,
        ];
    }

    public function percentage(string $percent = '10.00'): static
    {
        return $this->state(['discount_type' => DiscountType::Percentage, 'discount_value' => Money::of($percent)]);
    }

    public function fixed(string $amount = '1000.00'): static
    {
        return $this->state(['discount_type' => DiscountType::Fixed, 'discount_value' => Money::of($amount)]);
    }

    public function forCourse(?Course $course = null): static
    {
        return $this->state(['course_id' => $course ?? Course::factory()]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'starts_at' => now()->subDays(60)->toDateString(),
            'ends_at' => now()->subDays(fake()->numberBetween(1, 30))->toDateString(),
        ]);
    }

    public function upcoming(): static
    {
        return $this->state(fn () => [
            'starts_at' => now()->addDays(fake()->numberBetween(1, 30))->toDateString(),
            'ends_at' => now()->addDays(60)->toDateString(),
        ]);
    }

    public function exhausted(): static
    {
        return $this->state(['max_uses' => 20, 'used_count' => 20]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
