<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ordered syllabus modules of a course. New modules are appended last;
 * reorder() rewrites sort_order (1…n) atomically.
 */
class CourseModuleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, CourseModule> */
    public function list(Course $course): Collection
    {
        return $course->modules()
            ->withCount('documents')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{title: string, description: string|null, duration_hours: string|null}  $data
     */
    public function create(Course $course, array $data): CourseModule
    {
        return DB::transaction(function () use ($course, $data): CourseModule {
            // Serialize concurrent additions to the same course so positions never collide.
            Course::query()->whereKey($course->getKey())->lockForUpdate()->firstOrFail();

            $last = (int) CourseModule::query()->where('course_id', $course->getKey())->max('sort_order');

            $module = $course->modules()->create([
                ...$data,
                'sort_order' => $last + 1,
            ]);

            return $module->loadCount('documents');
        });
    }

    /**
     * @param  array{title: string, description: string|null, duration_hours: string|null}  $data
     */
    public function update(CourseModule $module, array $data): CourseModule
    {
        $module->fill($data)->save();

        return $module->loadCount('documents');
    }

    /**
     * Deletes the module; its documents stay on the course without a module and
     * the following modules move up one position.
     */
    public function delete(CourseModule $module): void
    {
        DB::transaction(function () use ($module): void {
            Course::query()->whereKey($module->course_id)->lockForUpdate()->firstOrFail();

            CourseDocument::withTrashed()
                ->where('course_module_id', $module->getKey())
                ->update(['course_module_id' => null]);

            $module->delete();

            CourseModule::query()
                ->where('course_id', $module->course_id)
                ->where('sort_order', '>', $module->sort_order)
                ->decrement('sort_order');
        });
    }

    /**
     * Sets sort_order = position (1-based) for every module of the course.
     * $ids must contain exactly the course's module ids, each once.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CourseModule>
     */
    public function reorder(Course $course, array $ids): Collection
    {
        DB::transaction(function () use ($course, $ids): void {
            Course::query()->whereKey($course->getKey())->lockForUpdate()->firstOrFail();

            $current = CourseModule::query()
                ->where('course_id', $course->getKey())
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $requested = array_map('intval', $ids);
            $sortedCurrent = $current;
            $sortedRequested = $requested;
            sort($sortedCurrent);
            sort($sortedRequested);

            if ($sortedCurrent !== $sortedRequested) {
                throw new BusinessRuleException(
                    'The module order must list every module of this course exactly once.',
                    422,
                    ['ids' => ['The ids must contain exactly the modules of this course.']],
                    'invalid_module_order',
                );
            }

            foreach ($requested as $index => $id) {
                CourseModule::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            if ($current !== $requested) {
                $this->audit->log('course.modules_reordered', $course, ['order' => $current], ['order' => $requested]);
            }
        });

        return $this->list($course);
    }
}
