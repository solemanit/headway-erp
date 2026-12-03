<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Http\Requests\Api\V1\Academic\Concerns\NormalizesBooleanInput;
use App\Models\CourseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules for creating and updating a course category. The slug is
 * generated from the name by the service and is not accepted as input.
 */
abstract class CourseCategoryRequest extends FormRequest
{
    use NormalizesBooleanInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }

        $this->normalizeBooleans(['is_active']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Soft-deleted categories keep their name (the database index is unique across all rows).
            'name' => ['required', 'string', 'max:100', Rule::unique('course_categories', 'name')->ignore($this->category()?->getKey())],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{name: string, description: string|null, is_active: bool} */
    public function categoryData(): array
    {
        $description = $this->filled('description') ? trim($this->string('description')->toString()) : null;

        return [
            'name' => $this->string('name')->toString(),
            'description' => $description,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : ($this->category()?->is_active ?? true),
        ];
    }

    /** The category being updated, or null when creating. */
    protected function category(): ?CourseCategory
    {
        $category = $this->route('course_category');

        return $category instanceof CourseCategory ? $category : null;
    }
}
