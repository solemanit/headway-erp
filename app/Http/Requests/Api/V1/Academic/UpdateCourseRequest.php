<?php

namespace App\Http\Requests\Api\V1\Academic;

/**
 * PUT /api/v1/courses/{course} — JSON, or multipart sent as POST with
 * `_method=PUT`. A new `thumbnail` replaces the current one;
 * `remove_thumbnail=1` removes it. The status is changed only through the
 * activate / deactivate / archive actions (a `status` field is ignored).
 */
class UpdateCourseRequest extends CourseRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'remove_thumbnail' => ['sometimes', 'boolean'],
        ];
    }

    public function removeThumbnail(): bool
    {
        return ! $this->hasFile('thumbnail') && $this->boolean('remove_thumbnail');
    }
}
