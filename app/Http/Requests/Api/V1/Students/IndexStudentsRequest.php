<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/students — ?search=&filter[status]=active,inactive&filter[gender]=
 * &filter[registration_from]=&filter[registration_to]=&filter[course_id]=&filter[batch_id]=
 * &filter[has_due]=1&sort=-registration_date&per_page= (unknown filters/sorts are
 * rejected by spatie/laravel-query-builder).
 */
class IndexStudentsRequest extends FormRequest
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
            'filter.status' => ['nullable', 'string', 'max:100', $this->enumList(StudentStatus::values())],
            'filter.gender' => ['nullable', 'string', 'max:50', $this->enumList(Gender::values())],
            'filter.registration_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.registration_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.registration_from'],
            'filter.course_id' => ['nullable', 'string', 'max:200', 'regex:/^\d+(,\d+)*$/'],
            'filter.batch_id' => ['nullable', 'string', 'max:200', 'regex:/^\d+(,\d+)*$/'],
            'filter.has_due' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'filter.registration_from.date_format' => 'The registration from filter must be a date in the format Y-m-d.',
            'filter.registration_to.date_format' => 'The registration to filter must be a date in the format Y-m-d.',
            'filter.registration_to.after_or_equal' => 'The registration to filter must be on or after the registration from filter.',
            'filter.course_id.regex' => 'The course filter must be a course id or a comma-separated list of ids.',
            'filter.batch_id.regex' => 'The batch filter must be a batch id or a comma-separated list of ids.',
            'filter.has_due.in' => 'The has due filter must be 1 or 0.',
        ];
    }

    /**
     * A single enum value or a comma-separated list of them.
     *
     * @param  list<string>  $allowed
     */
    private function enumList(array $allowed): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
            $values = array_map('trim', explode(',', (string) $value));
            $invalid = array_diff($values, $allowed);

            if ($invalid !== []) {
                $fail('The selected :attribute is invalid. Allowed values: '.implode(', ', $allowed).'.');
            }
        };
    }
}
