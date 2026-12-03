<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\CourseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option for a course category: {id, label, name, slug}.
 *
 * @property CourseCategory $resource
 */
class CourseCategoryOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $category = $this->resource;

        return [
            'id' => $category->id,
            'label' => $category->name,
            'name' => $category->name,
            'slug' => $category->slug,
        ];
    }
}
