<?php

namespace App\Http\Requests\Api\V1\Academic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/courses/{course}/documents — ?search= (title, file name)
 *   &filter[course_module_id]={id}|none&sort=title|created_at|updated_at|size_bytes|version&per_page=
 */
class IndexCourseDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'array'],
            'filter.course_module_id' => ['nullable', 'string', 'regex:/^(none|[1-9][0-9]{0,18})$/'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'filter.course_module_id.regex' => 'The module filter must be a module id or "none".',
        ];
    }

    public function search(): ?string
    {
        $search = trim($this->string('search')->toString());

        return $search === '' ? null : $search;
    }
}
