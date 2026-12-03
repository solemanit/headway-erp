<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\DurationUnit;
use App\Enums\EmploymentStatus;
use App\Http\Requests\Api\V1\Academic\Concerns\NormalizesBooleanInput;
use App\Models\Course;
use App\Support\FileRules;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules for creating and updating a course (JSON or multipart with an
 * optional `thumbnail` image). The code is normalized to upper case.
 * Coordinator and instructor must be active employees, the instructor flagged
 * as an instructor; on update an unchanged assignment is accepted as is.
 */
abstract class CourseRequest extends FormRequest
{
    use NormalizesBooleanInput;

    /** Letters, digits and . _ / - (after upper-casing), starting with a letter or digit. */
    public const string CODE_PATTERN = '/^[A-Z0-9][A-Z0-9._\/-]*$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('code'))) {
            $merge['code'] = mb_strtoupper(trim($this->input('code')));
        }
        if (is_string($this->input('name'))) {
            $merge['name'] = preg_replace('/\s+/u', ' ', trim($this->input('name')));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }

        $this->normalizeBooleans(['is_discount_eligible', 'remove_thumbnail']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $course = $this->course();

        return [
            // Soft-deleted courses keep their code (the database index is unique across all rows).
            'code' => ['required', 'string', 'max:30', 'regex:'.self::CODE_PATTERN, Rule::unique('courses', 'code')->ignore($course?->getKey())],
            'name' => ['required', 'string', 'max:200'],
            'course_category_id' => ['nullable', 'integer', Rule::exists('course_categories', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:20000'],
            'duration' => ['required', 'integer', 'min:1', 'max:65535'],
            'duration_unit' => ['required', Rule::enum(DurationUnit::class)],
            'regular_fee' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'is_discount_eligible' => ['sometimes', 'boolean'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'coordinator_id' => ['nullable', 'integer', ...$this->employeeRules('coordinator_id', false)],
            'instructor_id' => ['nullable', 'integer', ...$this->employeeRules('instructor_id', true)],
            'thumbnail' => ['nullable', ...FileRules::image()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.regex' => 'The course code may only contain letters, digits and . _ / - characters.',
            'code.unique' => 'This course code is already in use.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            'coordinator_id.exists' => 'The coordinator must be an active employee.',
            'instructor_id.exists' => 'The instructor must be an active employee marked as an instructor.',
            'course_category_id.exists' => 'The selected category does not exist.',
            'thumbnail.mimes' => 'The thumbnail must be a JPG, PNG or WebP image.',
            'thumbnail.mimetypes' => 'The thumbnail must be a JPG, PNG or WebP image.',
            'thumbnail.extensions' => 'The thumbnail must be a JPG, PNG or WebP image.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'course_category_id' => 'category',
            'coordinator_id' => 'coordinator',
            'instructor_id' => 'instructor',
        ];
    }

    /**
     * Validated course attributes for CourseService (no status, no thumbnail).
     *
     * @return array{code: string, name: string, course_category_id: int|null, description: string|null, duration: int, duration_unit: string, regular_fee: string, is_discount_eligible: bool, start_date: string|null, end_date: string|null, coordinator_id: int|null, instructor_id: int|null}
     */
    public function courseData(): array
    {
        $course = $this->course();
        $description = $this->filled('description') ? trim($this->string('description')->toString()) : null;

        return [
            'code' => $this->string('code')->toString(),
            'name' => $this->string('name')->toString(),
            'course_category_id' => $this->nullableInteger('course_category_id'),
            'description' => $description === '' ? null : $description,
            'duration' => $this->integer('duration'),
            'duration_unit' => $this->string('duration_unit')->toString(),
            'regular_fee' => Money::of($this->string('regular_fee')->toString()),
            'is_discount_eligible' => $this->has('is_discount_eligible')
                ? $this->boolean('is_discount_eligible')
                : ($course?->is_discount_eligible ?? true),
            'start_date' => $this->filled('start_date') ? $this->string('start_date')->toString() : null,
            'end_date' => $this->filled('end_date') ? $this->string('end_date')->toString() : null,
            'coordinator_id' => $this->nullableInteger('coordinator_id'),
            'instructor_id' => $this->nullableInteger('instructor_id'),
        ];
    }

    /** The course being updated, or null when creating. */
    protected function course(): ?Course
    {
        $course = $this->route('course');

        return $course instanceof Course ? $course : null;
    }

    /**
     * Active (non-deleted) employee; instructors must also be flagged is_instructor.
     * An unchanged assignment on update is accepted even if the employee has since left.
     *
     * @return list<mixed>
     */
    private function employeeRules(string $field, bool $instructor): array
    {
        $course = $this->course();
        $value = $this->input($field);

        if ($course !== null && $value !== null && is_numeric($value) && (int) $value === (int) $course->getAttribute($field)) {
            return [Rule::exists('employees', 'id')];
        }

        $rule = Rule::exists('employees', 'id')
            ->whereNull('deleted_at')
            ->where('employment_status', EmploymentStatus::Active->value);

        if ($instructor) {
            $rule->where('is_instructor', true);
        }

        return [$rule];
    }

    private function nullableInteger(string $key): ?int
    {
        return $this->filled($key) ? $this->integer($key) : null;
    }
}
