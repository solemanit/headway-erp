<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Support\ExportResponder;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/courses/export?format=xlsx|pdf — the same search, filters and
 * sorts as the course list (pagination parameters are ignored).
 */
class ExportCoursesRequest extends IndexCoursesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => ['nullable', 'string', Rule::in(ExportResponder::FORMATS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'format.in' => 'The format must be one of: '.implode(', ', ExportResponder::FORMATS).'.',
        ];
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? strtolower($this->string('format')->toString()) : 'xlsx';
    }
}
