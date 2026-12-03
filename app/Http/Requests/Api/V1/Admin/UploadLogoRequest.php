<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;

/** POST /settings/logo — multipart upload of the institute logo (jpg, jpeg, png, webp). */
class UploadLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'logo' => ['required', ...FileRules::image()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'logo.mimes' => 'The logo must be a JPG, PNG or WebP image.',
            'logo.mimetypes' => 'The logo must be a JPG, PNG or WebP image.',
            'logo.extensions' => 'The logo must be a JPG, PNG or WebP image.',
        ];
    }
}
