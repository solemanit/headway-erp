<?php

namespace Database\Seeders;

use App\Models\CourseCategory;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the default course categories. Idempotent, keyed by name (soft-deleted
 * categories included, and left deleted); existing categories are not changed.
 */
class CourseCategorySeeder extends Seeder
{
    /** @var array<string, string> name => description */
    public const array CATEGORIES = [
        'Web Development' => 'Front-end, back-end and full-stack web application development.',
        'Graphic Design' => 'Visual design, branding, UI/UX and Adobe Creative Suite.',
        'Digital Marketing' => 'SEO, social media marketing, paid ads and content marketing.',
        'Networking' => 'Computer networking, routing & switching and server administration.',
        'Programming' => 'Programming fundamentals, problem solving and software development.',
        'Office Applications' => 'Microsoft Office, typing and everyday computer skills.',
    ];

    public function run(): void
    {
        AuditLogger::withoutAuditing(function (): void {
            foreach (self::CATEGORIES as $name => $description) {
                CourseCategory::withTrashed()->firstOrCreate(
                    ['name' => $name],
                    ['slug' => Str::slug($name), 'description' => $description, 'is_active' => true],
                );
            }
        });
    }
}
