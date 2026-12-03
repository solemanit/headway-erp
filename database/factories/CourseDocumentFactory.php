<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Metadata only: no file is written to disk. Tests that download documents
 * must put a file at `file_path` on the `local` disk themselves.
 *
 * @extends Factory<CourseDocument>
 */
class CourseDocumentFactory extends Factory
{
    /** @var array<string, string> extension => mime type */
    private const array TYPES = [
        'pdf' => 'application/pdf',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'zip' => 'application/zip',
    ];

    private const array TITLES = [
        'Course Outline', 'Lecture Slides', 'Lab Manual', 'Assignment Brief', 'Practice Exercises',
        'Reference Handout', 'Project Starter Files', 'Cheat Sheet', 'Exam Preparation Guide',
    ];

    public function definition(): array
    {
        $extension = fake()->randomElement(array_keys(self::TYPES));
        $title = fake()->randomElement(self::TITLES);

        return [
            'course_id' => Course::factory(),
            'course_module_id' => null,
            'title' => $title,
            'description' => null,
            'file_path' => fn (array $attributes) => "course-documents/{$attributes['course_id']}/".Str::random(40).".{$extension}",
            'original_name' => Str::slug($title).'.'.$extension,
            'mime_type' => self::TYPES[$extension],
            'extension' => $extension,
            'size_bytes' => fake()->numberBetween(40_000, 8_000_000),
            'version' => 1,
            'uploaded_by' => User::factory(),
        ];
    }

    /** Attaches the document to a module of the same course. */
    public function forModule(CourseModule $module): static
    {
        return $this->state(['course_id' => $module->course_id, 'course_module_id' => $module->getKey()]);
    }
}
