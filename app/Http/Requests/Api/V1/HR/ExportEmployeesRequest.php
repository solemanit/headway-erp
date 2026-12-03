<?php

namespace App\Http\Requests\Api\V1\HR;

/**
 * GET /api/v1/employees/export?format=xlsx|pdf plus the list filters.
 */
class ExportEmployeesRequest extends IndexEmployeesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => ['nullable', 'string', 'in:xlsx,pdf'],
        ];
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? $this->string('format')->toString() : 'xlsx';
    }
}
