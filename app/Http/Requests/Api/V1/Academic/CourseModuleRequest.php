<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared rules for creating and updating a course module. The position is
 * managed by the API (new modules go last; see the reorder endpoint).
 */
abstract class CourseModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => preg_replace('/\s+/u', ' ', trim($this->input('title')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'duration_hours' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999.99'],
        ];
    }

    /** @return array{title: string, description: string|null, duration_hours: string|null} */
    public function moduleData(): array
    {
        $description = $this->filled('description') ? trim($this->string('description')->toString()) : null;

        return [
            'title' => $this->string('title')->toString(),
            'description' => $description === '' ? null : $description,
            'duration_hours' => $this->filled('duration_hours') ? Money::of($this->string('duration_hours')->toString()) : null,
        ];
    }
}
