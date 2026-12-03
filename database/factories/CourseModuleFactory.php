<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseModule;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseModule>
 */
class CourseModuleFactory extends Factory
{
    private const array TITLES = [
        'Introduction & Environment Setup', 'Core Concepts and Fundamentals', 'Hands-on Lab Practice',
        'Working with Real-world Projects', 'Tools, Workflow & Best Practices', 'Debugging & Troubleshooting',
        'Client Communication & Freelancing', 'Portfolio Building', 'Mid-term Assessment', 'Capstone Project',
        'Industry Case Studies', 'Final Exam & Certification',
    ];

    /** Position offset within one create()/make() call, so count(n) yields increasing sort orders. */
    private int $batchOffset = 0;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'title' => fake()->randomElement(self::TITLES),
            'description' => fake()->randomElement([null, 'Lecture, live demonstration and guided lab work.']),
            'sort_order' => fn (array $attributes) => (int) CourseModule::query()->where('course_id', $attributes['course_id'])->max('sort_order') + ++$this->batchOffset,
            'duration_hours' => Money::of(fake()->numberBetween(2, 12) * 2),
        ];
    }
}
