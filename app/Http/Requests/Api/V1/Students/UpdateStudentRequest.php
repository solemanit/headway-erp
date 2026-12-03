<?php

namespace App\Http\Requests\Api\V1\Students;

/**
 * PUT /api/v1/students/{student} — profile fields with the same rules as the
 * registration. Multipart clients send POST with _method=PUT. A new photo
 * replaces the current one; remove_photo=1 deletes it (not both at once).
 * Status is not editable here: use POST /students/{student}/status.
 * A blank registration_date keeps the current one.
 */
class UpdateStudentRequest extends StudentFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = $this->profileRules();
        $rules['photo'] = ['prohibited_if_accepted:remove_photo', ...$rules['photo']];
        $rules['remove_photo'] = ['nullable', 'boolean'];

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'photo.prohibited_if_accepted' => 'Upload a new photo or remove the current one, not both.',
        ];
    }

    public function removesPhoto(): bool
    {
        return $this->boolean('remove_photo');
    }

    /** @return array<string, string|null> */
    public function studentData(): array
    {
        $data = $this->profileData();

        $registrationDate = $this->text('registration_date');
        if ($registrationDate !== null) {
            $data['registration_date'] = $registrationDate;
        }

        return $data;
    }
}
