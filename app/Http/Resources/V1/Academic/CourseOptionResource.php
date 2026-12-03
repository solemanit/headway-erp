<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\Course;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option for a course: {id, label: "CODE · Name", code, name, regular_fee, is_discount_eligible}.
 *
 * @property Course $resource
 */
class CourseOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $course = $this->resource;

        return [
            'id' => $course->id,
            'label' => $course->code.' · '.$course->name,
            'code' => $course->code,
            'name' => $course->name,
            'regular_fee' => Money::of($course->regular_fee),
            'is_discount_eligible' => $course->is_discount_eligible,
        ];
    }
}
