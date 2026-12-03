<?php

namespace App\Http\Requests\Api\V1\HR;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\SalaryType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Services\HR\EmployeeService;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/employees (employee_code is generated).
 *
 * - The designation must belong to the chosen department.
 * - A newly chosen department/designation must be active.
 * - user_id links an existing (not deleted) login that is not linked to
 *   another employee.
 * - Salary, bank and national ID values need employees.edit (checked by the
 *   controller through EmployeePolicy::setSensitive).
 */
class StoreEmployeeRequest extends FormRequest
{
    /** Columns with a database default: a null value means "use the default" / "leave unchanged". */
    private const array DEFAULTED = ['employment_type', 'employment_status', 'is_instructor', 'salary_type', 'basic_salary'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'national_id' => ['nullable', 'string', 'max:30', 'regex:/^[0-9A-Za-z\-]{5,30}$/'],
            'address' => ['nullable', 'string', 'max:1000'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')->whereNull('deleted_at')],
            'user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
                $this->employee() !== null
                    ? Rule::unique('employees', 'user_id')->ignore($this->employee()->getKey())
                    : Rule::unique('employees', 'user_id'),
            ],
            'joining_date' => ['nullable', 'date_format:Y-m-d'],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'employment_status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'is_instructor' => ['nullable', 'boolean'],
            'salary_type' => ['nullable', Rule::enum(SalaryType::class)],
            'basic_salary' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_no' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z\-\s]{4,50}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => 'The phone number may only contain digits, spaces and + - ( ) characters.',
            'national_id.regex' => 'The national ID may only contain letters, digits and dashes.',
            'bank_account_no.regex' => 'The bank account number may only contain letters, digits, spaces and dashes.',
            'user_id.unique' => 'This user account is already linked to another employee.',
            'user_id.exists' => 'The selected user account does not exist.',
            'date_of_birth.before' => 'The date of birth must be a date in the past.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['department_id', 'designation_id'])) {
                    return;
                }

                $this->validateOrganisation($validator);
            },
        ];
    }

    /**
     * Validated attributes ready for Employee::fill().
     *
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $data = $this->validated();

        foreach (self::DEFAULTED as $key) {
            if (array_key_exists($key, $data) && $data[$key] === null) {
                unset($data[$key]);
            }
        }

        if (array_key_exists('is_instructor', $data)) {
            $data['is_instructor'] = (bool) $data['is_instructor'];
        }
        if (array_key_exists('basic_salary', $data)) {
            $data['basic_salary'] = Money::of($data['basic_salary']);
        }
        if (array_key_exists('email', $data) && is_string($data['email'])) {
            $data['email'] = mb_strtolower(trim($data['email']));
        }
        foreach (['department_id', 'designation_id', 'user_id'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }

    /** Whether a salary, bank or national ID value was sent. */
    public function sendsSensitiveFields(): bool
    {
        foreach (EmployeeService::SENSITIVE_ATTRIBUTES as $field) {
            if ($this->filled($field)) {
                return true;
            }
        }

        return false;
    }

    /** The employee being updated (null when creating). */
    protected function employee(): ?Employee
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee ? $employee : null;
    }

    private function validateOrganisation(Validator $validator): void
    {
        $employee = $this->employee();

        $departmentId = $this->has('department_id') ? $this->input('department_id') : $employee?->department_id;
        $designationId = $this->has('designation_id') ? $this->input('designation_id') : $employee?->designation_id;
        $departmentId = $departmentId === null ? null : (int) $departmentId;
        $designationId = $designationId === null ? null : (int) $designationId;

        $departmentChanged = $departmentId !== null && $departmentId !== ($employee?->department_id === null ? null : (int) $employee->department_id);
        if ($departmentChanged && ! Department::query()->whereKey($departmentId)->value('is_active')) {
            $validator->errors()->add('department_id', 'The selected department is inactive.');

            return;
        }

        if ($designationId === null) {
            return;
        }

        $designation = Designation::query()->whereKey($designationId)->first(['id', 'department_id', 'is_active']);
        if ($designation === null) {
            $validator->errors()->add('designation_id', 'The selected designation does not exist.');

            return;
        }

        if ($departmentId === null || (int) $designation->department_id !== $departmentId) {
            $validator->errors()->add('designation_id', 'The designation does not belong to the selected department.');

            return;
        }

        $designationChanged = $designationId !== ($employee?->designation_id === null ? null : (int) $employee->designation_id);
        if ($designationChanged && ! $designation->is_active) {
            $validator->errors()->add('designation_id', 'The selected designation is inactive.');
        }
    }
}
