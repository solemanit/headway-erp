<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/auth/profile/avatar — JPG/PNG/WebP up to 2 MB. */
class UpdateAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:2048',
                'dimensions:max_width=5000,max_height=5000',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'avatar.max' => 'The profile picture may not be larger than 2 MB.',
            'avatar.mimes' => 'The profile picture must be a JPG, PNG or WebP image.',
            'avatar.mimetypes' => 'The profile picture must be a JPG, PNG or WebP image.',
        ];
    }
}
