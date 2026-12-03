<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Models\CourseDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT /api/v1/course-documents/{document} — {title, description?, course_module_id?} (metadata only; use replace for the file). */
class UpdateCourseDocumentRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:2000'],
            'course_module_id' => [
                'nullable',
                'integer',
                Rule::exists('course_modules', 'id')->where('course_id', $this->document()->course_id),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'course_module_id.exists' => 'The selected module does not belong to this course.',
        ];
    }

    /** @return array{title: string, description: string|null, course_module_id: int|null} */
    public function documentData(): array
    {
        $description = trim($this->string('description')->toString());

        return [
            'title' => $this->string('title')->toString(),
            'description' => $description === '' ? null : $description,
            'course_module_id' => $this->filled('course_module_id') ? $this->integer('course_module_id') : null,
        ];
    }

    private function document(): CourseDocument
    {
        /** @var CourseDocument */
        return $this->route('document');
    }
}
