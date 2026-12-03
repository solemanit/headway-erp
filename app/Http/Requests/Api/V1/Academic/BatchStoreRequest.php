<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Services\Academic\BatchService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/batches.
 *
 * code is optional (generated as "{COURSE_CODE}-B{nn}" when empty); class_days
 * is a subset of sat, sun, mon, tue, wed, thu, fri; times are H:i (or H:i:s);
 * end_date ≥ start_date and end_time > start_time; a new batch is upcoming
 * (or running when it has already started). Course/instructor business rules
 * are enforced by BatchService.
 */
class BatchStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }

        if (is_array($this->input('class_days'))) {
            $this->merge(['class_days' => array_map(
                fn (mixed $day) => is_string($day) ? mb_strtolower(trim($day)) : $day,
                $this->input('class_days'),
            )]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9\-_\/.]*$/', $this->uniqueCodeRule()],
            'name' => ['required', 'string', 'max:150'],
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'instructor_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'class_days' => ['nullable', 'array', 'max:7'],
            'class_days.*' => ['required', 'string', 'distinct', Rule::in(BatchService::CLASS_DAYS)],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'room' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'status' => ['nullable', Rule::in([BatchStatus::Upcoming->value, BatchStatus::Running->value])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.unique' => 'This batch code is already in use.',
            'code.regex' => 'The code may only contain letters, numbers and - _ / . characters.',
            'class_days.*.in' => 'Class days must be one of: '.implode(', ', BatchService::CLASS_DAYS).'.',
            'status.in' => 'A new batch must be upcoming or running.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $batch = $this->batch();

                if (! $validator->errors()->hasAny(['start_date', 'end_date'])) {
                    $start = $this->effective('start_date', $batch?->start_date?->toDateString());
                    $end = $this->effective('end_date', $batch?->end_date?->toDateString());
                    if ($start !== null && $end !== null && $end < $start) {
                        $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
                    }
                }

                if (! $validator->errors()->hasAny(['start_time', 'end_time'])) {
                    $start = $this->effectiveTime('start_time', $batch?->start_time);
                    $end = $this->effectiveTime('end_time', $batch?->end_time);
                    if (($start === null) !== ($end === null)) {
                        $validator->errors()->add($start === null ? 'start_time' : 'end_time', 'The start and end time must be given together.');
                    } elseif ($start !== null && $end !== null && $end <= $start) {
                        $validator->errors()->add('end_time', 'The end time must be after the start time.');
                    }
                }
            },
        ];
    }

    /**
     * Validated attributes ready for Batch::fill().
     *
     * @return array<string, mixed>
     */
    public function batchData(): array
    {
        $data = $this->validated();

        foreach (['capacity', 'status', 'code'] as $key) {
            if (array_key_exists($key, $data) && ($data[$key] === null || $data[$key] === '')) {
                unset($data[$key]);
            }
        }

        if (array_key_exists('class_days', $data)) {
            $days = array_values(array_intersect(BatchService::CLASS_DAYS, (array) $data['class_days']));
            $data['class_days'] = $days === [] ? null : $days;
        }

        foreach (['course_id', 'instructor_id', 'capacity'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }

    /** The batch being updated (null when creating). */
    protected function batch(): ?Batch
    {
        $batch = $this->route('batch');

        return $batch instanceof Batch ? $batch : null;
    }

    protected function uniqueCodeRule(): Unique
    {
        $rule = Rule::unique('batches', 'code');
        $batch = $this->batch();

        return $batch !== null ? $rule->ignore($batch->getKey()) : $rule;
    }

    private function effective(string $key, ?string $current): ?string
    {
        if (! $this->has($key)) {
            return $current;
        }

        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Time as H:i:s for comparison. */
    private function effectiveTime(string $key, ?string $current): ?string
    {
        $value = $this->effective($key, $current);

        return $value === null ? null : CarbonImmutable::parse($value)->format('H:i:s');
    }
}
