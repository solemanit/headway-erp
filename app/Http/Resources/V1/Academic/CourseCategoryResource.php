<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\CourseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A course category.
 *
 * @property CourseCategory $resource
 */
class CourseCategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $category = $this->resource;
        $actor = $request->user();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'is_active' => $category->is_active,
            'courses_count' => $this->whenCounted('courses'),
            'created_at' => $category->created_at?->toIso8601String(),
            'updated_at' => $category->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, fn () => [
                'edit' => $actor->can('update', $category),
                'delete' => $actor->can('delete', $category),
            ]),
        ];
    }
}
