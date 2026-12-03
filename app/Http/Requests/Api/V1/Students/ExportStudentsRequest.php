<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Support\ExportResponder;
use Illuminate\Validation\Rule;

/** GET /api/v1/students/export?format=xlsx|pdf with the list's search, filters and sort. */
class ExportStudentsRequest extends IndexStudentsRequest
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
            ...parent::messages(),
            'format.in' => 'The format must be one of: '.implode(', ', ExportResponder::FORMATS).'.',
        ];
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? $this->string('format')->lower()->toString() : 'xlsx';
    }
}
