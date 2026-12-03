<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\CourseModule;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A module (syllabus unit) of a course, ordered by sort_order.
 *
 * @property CourseModule $resource
 */
class CourseModuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $module = $this->resource;

        return [
            'id' => $module->id,
            'course_id' => $module->course_id,
            'title' => $module->title,
            'description' => $module->description,
            'sort_order' => $module->sort_order,
            'duration_hours' => $module->duration_hours === null ? null : Money::of($module->duration_hours),
            'documents_count' => $this->whenCounted('documents'),
            'created_at' => $module->created_at?->toIso8601String(),
            'updated_at' => $module->updated_at?->toIso8601String(),
        ];
    }
}
