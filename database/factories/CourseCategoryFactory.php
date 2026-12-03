<?php

namespace Database\Factories;

use App\Models\CourseCategory;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Category names are "{discipline}{program}" (e.g. "Networking Bootcamp",
 * "Web Development Diploma (Uttara)"), never the bare discipline names seeded
 * by CourseCategorySeeder. CourseFactory picks course titles matching the
 * discipline the name starts with.
 *
 * @extends Factory<CourseCategory>
 */
class CourseCategoryFactory extends Factory
{
    use GeneratesBangladeshiData;

    public const array DISCIPLINES = [
        'Web Development', 'Graphic Design', 'Digital Marketing', 'Networking', 'Programming',
        'Office Applications', 'Cyber Security', 'Video Editing', 'Mobile App Development', 'Data Science',
    ];

    private const array PROGRAMS = [' Bootcamp', ' Diploma', ' Professional Track', ' Certificate Program', ' Short Courses'];

    private const array CAMPUSES = ['', ' (Dhanmondi)', ' (Uttara)', ' (Mirpur)', ' (Chattogram)'];

    public function definition(): array
    {
        $pool = [];
        foreach (self::DISCIPLINES as $discipline) {
            foreach (self::PROGRAMS as $program) {
                foreach (self::CAMPUSES as $campus) {
                    $pool[] = $discipline.$program.$campus;
                }
            }
        }

        $name = $this->uniqueFromPool($pool);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => "Hands-on {$name} courses with industry projects and job placement support.",
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
