<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** POST /api/v1/course-documents/{document}/replace (multipart/form-data) — `file`: the new version of the document. */
class ReplaceCourseDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', ...FileRules::document()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $types = implode(', ', FileRules::documentExtensions());

        return [
            'file.mimes' => "The file must be one of: {$types}.",
            'file.mimetypes' => "The file must be one of: {$types}.",
            'file.extensions' => "The file must be one of: {$types}.",
        ];
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
