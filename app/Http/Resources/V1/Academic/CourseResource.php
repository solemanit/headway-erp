<?php

namespace App\Http\Resources\V1\Academic;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Employee;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A course. Relations (category, instructor, coordinator, modules) and counts
 * (enrollments, active enrollments, batches, documents, modules) appear only
 * when loaded. The thumbnail is exposed as a public URL, never as a path.
 *
 * @property Course $resource
 */
class CourseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $course = $this->resource;
        $actor = $request->user();

        return [
            'id' => $course->id,
            'code' => $course->code,
            'name' => $course->name,
            'course_category_id' => $course->course_category_id,
            'category' => $this->whenLoaded('category', fn () => $course->category === null ? null : [
                'id' => $course->category->id,
                'name' => $course->category->name,
                'slug' => $course->category->slug,
            ]),
            'description' => $course->description,
            'duration' => $course->duration,
            'duration_unit' => $course->duration_unit->value,
            'duration_unit_label' => $course->duration_unit->label(),
            'duration_label' => $course->duration.' '.Str::plural(Str::singular($course->duration_unit->label()), $course->duration),
            'regular_fee' => Money::of($course->regular_fee),
            'is_discount_eligible' => $course->is_discount_eligible,
            'thumbnail_url' => $course->thumbnail_url,
            'status' => $course->status->value,
            'status_label' => $course->status->label(),
            'start_date' => $course->start_date?->toDateString(),
            'end_date' => $course->end_date?->toDateString(),
            'coordinator_id' => $course->coordinator_id,
            'coordinator' => $this->whenLoaded('coordinator', fn () => self::employee($course->coordinator)),
            'instructor_id' => $course->instructor_id,
            'instructor' => $this->whenLoaded('instructor', fn () => self::employee($course->instructor)),
            'archived_at' => $course->archived_at?->toIso8601String(),
            'enrollments_count' => $this->whenCounted('enrollments'),
            'active_enrollments_count' => $this->whenCounted('active_enrollments'),
            'batches_count' => $this->whenCounted('batches'),
            'documents_count' => $this->whenCounted('documents'),
            'modules_count' => $this->whenCounted('modules'),
            'modules' => CourseModuleResource::collection($this->whenLoaded('modules')),
            'created_at' => $course->created_at?->toIso8601String(),
            'updated_at' => $course->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, function () use ($actor, $course): array {
                $changeStatus = $actor->can('changeStatus', $course);

                return [
                    'edit' => $actor->can('update', $course),
                    'delete' => $actor->can('delete', $course),
                    'duplicate' => $actor->can('duplicate', $course),
                    'activate' => $changeStatus && $course->status !== CourseStatus::Active,
                    'deactivate' => $changeStatus && $course->status === CourseStatus::Active,
                    'archive' => $changeStatus && $course->status !== CourseStatus::Archived,
                    'upload_documents' => $actor->can('create', [CourseDocument::class, $course]),
                ];
            }),
        ];
    }

    /** @return array{id: int, employee_code: string, name: string}|null */
    private static function employee(?Employee $employee): ?array
    {
        return $employee === null ? null : [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
        ];
    }
}
