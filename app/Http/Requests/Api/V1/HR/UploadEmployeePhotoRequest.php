<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/employees/{employee}/photo — multipart field "photo" (jpg, jpeg, png, webp). */
class UploadEmployeePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'photo' => ['required', ...FileRules::image()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.mimes' => 'The photo must be a JPG, PNG or WebP image.',
            'photo.mimetypes' => 'The photo must be a JPG, PNG or WebP image.',
            'photo.extensions' => 'The photo must be a JPG, PNG or WebP image.',
        ];
    }
}
