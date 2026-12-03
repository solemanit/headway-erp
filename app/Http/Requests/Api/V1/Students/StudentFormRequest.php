<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Enums\Gender;
use App\Support\FileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Profile fields shared by the registration (POST /students) and update
 * (PUT /students/{student}) forms. Both accept multipart/form-data so the
 * photo can be sent in the same request.
 */
abstract class StudentFormRequest extends FormRequest
{
    /** Phone format (docs/ARCHITECTURE.md §3.8). */
    public const string PHONE_REGEX = '/^[0-9+\-\s()]{6,20}$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    protected function profileRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'father_name' => ['required', 'string', 'max:150'],
            'mother_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:'.self::PHONE_REGEX],
            'alt_phone' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_REGEX],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'present_address' => ['nullable', 'string', 'max:500'],
            'permanent_address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => [
                'nullable', 'required_with:emergency_contact_name', 'string', 'max:30', 'regex:'.self::PHONE_REGEX,
            ],
            'emergency_contact_relation' => ['nullable', 'string', 'max:50'],
            'registration_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1990-01-01'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', ...FileRules::image()],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $phone = 'The :attribute may only contain digits, spaces and + - ( ) characters (6 to 20 characters).';
        $photo = 'The photo must be a JPG, PNG or WebP image.';

        return [
            'phone.regex' => $phone,
            'alt_phone.regex' => $phone,
            'emergency_contact_phone.regex' => $phone,
            'emergency_contact_phone.required_with' => 'The emergency contact phone is required when an emergency contact name is given.',
            'date_of_birth.before' => 'The date of birth must be a date before today.',
            'registration_date.before_or_equal' => 'The registration date cannot be in the future.',
            'photo.mimes' => $photo,
            'photo.mimetypes' => $photo,
            'photo.extensions' => $photo,
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'alt_phone' => 'alternative phone',
            'date_of_birth' => 'date of birth',
            'emergency_contact_name' => 'emergency contact name',
            'emergency_contact_phone' => 'emergency contact phone',
            'emergency_contact_relation' => 'emergency contact relation',
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    public function confirmsDuplicate(): bool
    {
        return $this->boolean('confirm_duplicate');
    }

    /**
     * Validated profile columns, normalized (whitespace collapsed in names and
     * phones, e-mail lower-cased, blanks stored as null).
     *
     * @return array<string, string|null>
     */
    protected function profileData(): array
    {
        return [
            'name' => $this->squished('name'),
            'father_name' => $this->squished('father_name'),
            'mother_name' => $this->squished('mother_name'),
            'phone' => $this->squished('phone'),
            'alt_phone' => $this->squished('alt_phone'),
            'email' => $this->text('email'),
            'gender' => $this->string('gender')->toString(),
            'date_of_birth' => $this->text('date_of_birth'),
            'present_address' => $this->text('present_address'),
            'permanent_address' => $this->text('permanent_address'),
            'emergency_contact_name' => $this->squished('emergency_contact_name'),
            'emergency_contact_phone' => $this->squished('emergency_contact_phone'),
            'emergency_contact_relation' => $this->squished('emergency_contact_relation'),
            'notes' => $this->text('notes'),
        ];
    }

    protected function text(string $key): ?string
    {
        $value = $this->validated($key);
        $value = is_string($value) ? trim($value) : null;

        return $value !== null && $value !== '' ? $value : null;
    }

    private function squished(string $key): ?string
    {
        $value = $this->text($key);

        return $value !== null ? Str::squish($value) : null;
    }
}
