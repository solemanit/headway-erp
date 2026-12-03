<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** POST /api/v1/students/{student}/photo — multipart upload (jpg, jpeg, png, webp; size from settings). */
class UploadStudentPhotoRequest extends FormRequest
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
        $message = 'The photo must be a JPG, PNG or WebP image.';

        return [
            'photo.mimes' => $message,
            'photo.mimetypes' => $message,
            'photo.extensions' => $message,
        ];
    }

    public function photo(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('photo');
    }
}
