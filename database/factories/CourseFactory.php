<?php

namespace Database\Factories;

use App\Enums\CourseStatus;
use App\Enums\DurationUnit;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Employee;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Realistic IT courses with BDT fees. The title, code prefix, fee and duration
 * follow the discipline of the course's category (one extra query to read the
 * category name). Default status is `active` so courses are enrollable.
 *
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    use GeneratesBangladeshiData;

    /** @var array<string, array{0: string, 1: list<array{0: string, 1: string, 2: int, 3: DurationUnit}>}> */
    private const array CATALOGUE = [
        'Web Development' => ['WEB', [
            ['Professional Web Development with MERN Stack', '30000.00', 6, DurationUnit::Months],
            ['Laravel & PHP Web Application Development', '25000.00', 5, DurationUnit::Months],
            ['Front-end Development with React', '18000.00', 4, DurationUnit::Months],
            ['WordPress Website Design & Development', '12000.00', 3, DurationUnit::Months],
        ]],
        'Graphic Design' => ['GD', [
            ['Professional Graphic Design', '15000.00', 4, DurationUnit::Months],
            ['Adobe Photoshop & Illustrator Masterclass', '10000.00', 3, DurationUnit::Months],
            ['UI/UX Design with Figma', '16000.00', 3, DurationUnit::Months],
        ]],
        'Digital Marketing' => ['DM', [
            ['Complete Digital Marketing', '14000.00', 4, DurationUnit::Months],
            ['Search Engine Optimization (SEO)', '12000.00', 3, DurationUnit::Months],
            ['Facebook & Google Ads Mastery', '9000.00', 8, DurationUnit::Weeks],
        ]],
        'Networking' => ['NET', [
            ['CCNA Routing & Switching', '22000.00', 4, DurationUnit::Months],
            ['MikroTik Network Administration (MTCNA)', '15000.00', 2, DurationUnit::Months],
            ['Linux Server Administration', '18000.00', 3, DurationUnit::Months],
        ]],
        'Programming' => ['PRG', [
            ['Python Programming for Beginners', '12000.00', 3, DurationUnit::Months],
            ['Java Programming Fundamentals', '14000.00', 3, DurationUnit::Months],
            ['C Programming & Problem Solving', '8000.00', 10, DurationUnit::Weeks],
        ]],
        'Office Applications' => ['OFC', [
            ['Computer Office Application', '5000.00', 2, DurationUnit::Months],
            ['Advanced Excel & Data Analysis', '8000.00', 6, DurationUnit::Weeks],
            ['Bangla & English Typing with MS Office', '4000.00', 30, DurationUnit::Days],
        ]],
        'Cyber Security' => ['SEC', [
            ['Ethical Hacking & Penetration Testing', '30000.00', 4, DurationUnit::Months],
            ['Cyber Security Fundamentals', '15000.00', 2, DurationUnit::Months],
        ]],
        'Video Editing' => ['VID', [
            ['Video Editing with Adobe Premiere Pro', '12000.00', 3, DurationUnit::Months],
            ['Motion Graphics with After Effects', '15000.00', 3, DurationUnit::Months],
        ]],
        'Mobile App Development' => ['APP', [
            ['Flutter Mobile App Development', '28000.00', 5, DurationUnit::Months],
            ['Android App Development with Kotlin', '26000.00', 5, DurationUnit::Months],
        ]],
        'Data Science' => ['DS', [
            ['Data Science & Machine Learning with Python', '35000.00', 6, DurationUnit::Months],
            ['Data Analytics with Power BI', '16000.00', 3, DurationUnit::Months],
        ]],
    ];

    public function definition(): array
    {
        $template = null;
        $templateFor = function (array $attributes) use (&$template): array {
            return $template ??= self::templateFor($attributes['course_category_id'] ?? null);
        };

        return [
            'course_category_id' => CourseCategory::factory(),
            'code' => fn (array $attributes) => $templateFor($attributes)['prefix'].'-'.fake()->unique()->numberBetween(1000, 9999),
            'name' => fn (array $attributes) => $templateFor($attributes)['name'],
            'description' => fn (array $attributes) => 'Job-oriented '.$templateFor($attributes)['name'].' course with live projects, '
                .'weekly assessments and certification from Headway IT.',
            'duration' => fn (array $attributes) => $templateFor($attributes)['duration'],
            'duration_unit' => fn (array $attributes) => $templateFor($attributes)['unit'],
            'regular_fee' => fn (array $attributes) => $templateFor($attributes)['fee'],
            'is_discount_eligible' => true,
            'thumbnail_path' => null,
            'status' => CourseStatus::Active,
            'start_date' => null,
            'end_date' => null,
            'coordinator_id' => null,
            'instructor_id' => null,
            'archived_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => CourseStatus::Active, 'archived_at' => null]);
    }

    public function draft(): static
    {
        return $this->state(['status' => CourseStatus::Draft, 'archived_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => CourseStatus::Inactive, 'archived_at' => null]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['status' => CourseStatus::Archived, 'archived_at' => now()->subDays(fake()->numberBetween(1, 90))]);
    }

    public function notDiscountEligible(): static
    {
        return $this->state(['is_discount_eligible' => false]);
    }

    /** Assigns a newly created instructor and coordinator. */
    public function withStaff(): static
    {
        return $this->state([
            'instructor_id' => Employee::factory()->instructor(),
            'coordinator_id' => Employee::factory(),
        ]);
    }

    /** Scheduled course with start/end dates around today. */
    public function scheduled(): static
    {
        return $this->state(function () {
            $start = now()->subDays(fake()->numberBetween(0, 60))->startOfDay();

            return ['start_date' => $start->toDateString(), 'end_date' => $start->addMonths(fake()->numberBetween(2, 6))->toDateString()];
        });
    }

    /** @return array{prefix: string, name: string, fee: string, duration: int, unit: DurationUnit} */
    private static function templateFor(mixed $categoryId): array
    {
        $categoryName = $categoryId === null ? null : CourseCategory::withTrashed()->whereKey($categoryId)->value('name');

        $discipline = null;
        if (is_string($categoryName)) {
            foreach (array_keys(self::CATALOGUE) as $candidate) {
                if (str_starts_with($categoryName, $candidate)) {
                    $discipline = $candidate;
                    break;
                }
            }
        }

        $discipline ??= fake()->randomElement(array_keys(self::CATALOGUE));
        [$prefix, $courses] = self::CATALOGUE[$discipline];
        [$name, $fee, $duration, $unit] = fake()->randomElement($courses);

        return ['prefix' => $prefix, 'name' => $name, 'fee' => $fee, 'duration' => $duration, 'unit' => $unit];
    }
}
