<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Models\Course;
use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/courses/{course}/documents (multipart/form-data):
 *   files[]            1–10 documents (pdf, doc, docx, ppt, pptx, xls, xlsx, zip — see FileRules::document())
 *   titles[]           optional title per file (same index); defaults to the file name without extension
 *   description        optional, applied to every uploaded file
 *   course_module_id   optional module of this course
 */
class StoreCourseDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $maxFiles = $this->maxFiles();

        return [
            'files' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            'files.*' => ['required', ...FileRules::document()],
            'titles' => ['nullable', 'array', 'max:'.$maxFiles],
            'titles.*' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'course_module_id' => [
                'nullable',
                'integer',
                Rule::exists('course_modules', 'id')->where('course_id', $this->course()->getKey()),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $types = implode(', ', FileRules::documentExtensions());

        return [
            'files.required' => 'Select at least one file to upload.',
            'files.max' => 'You can upload at most :max files at a time.',
            'files.*.mimes' => "Each file must be one of: {$types}.",
            'files.*.mimetypes' => "Each file must be one of: {$types}.",
            'files.*.extensions' => "Each file must be one of: {$types}.",
            'course_module_id.exists' => 'The selected module does not belong to this course.',
        ];
    }

    /** @return list<UploadedFile> */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('files', []), fn (mixed $file): bool => $file instanceof UploadedFile));
    }

    /** @return array<int, string|null> titles by file index */
    public function titles(): array
    {
        $titles = [];
        foreach (array_values((array) $this->input('titles', [])) as $index => $title) {
            $titles[$index] = is_string($title) ? $title : null;
        }

        return $titles;
    }

    public function description(): ?string
    {
        $description = trim($this->string('description')->toString());

        return $description === '' ? null : $description;
    }

    public function moduleId(): ?int
    {
        return $this->filled('course_module_id') ? $this->integer('course_module_id') : null;
    }

    private function course(): Course
    {
        /** @var Course */
        return $this->route('course');
    }

    private function maxFiles(): int
    {
        return max(1, (int) config('erp.uploads.max_files_per_request', 10));
    }
}
