<?php

namespace App\Services\HR;

use App\Enums\CourseStatus;
use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use App\Services\Files\FileStorageService;
use App\Services\Numbering\DocumentNumberService;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Employees (employees.* permissions).
 *
 * - employee_code is issued by DocumentNumberService ("employee": EMP-0001).
 * - Salary, bank details and the national ID are sensitive: the API exposes
 *   them only to users holding employees.edit (EmployeeResource) and they are
 *   masked ("********") in the automatic audit trail.
 * - Photos are private files on the local disk, served by an authorized endpoint.
 */
class EmployeeService
{
    /** Exposed only to users with employees.edit; masked in the audit trail. */
    public const array SENSITIVE_ATTRIBUTES = ['national_id', 'bank_account_no', 'bank_name', 'basic_salary', 'salary_type'];

    public const string PHOTO_DISK = 'local';

    public const string PHOTO_DIRECTORY = 'employees/photos';

    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly FileStorageService $files,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The list query shared by index and export. Filters: department_id,
     * designation_id, employment_status, employment_type, is_instructor,
     * date_from / date_to (joining date). Includes: department, designation, user.
     *
     * @return QueryBuilder<Employee>
     */
    public function query(?string $search): QueryBuilder
    {
        return QueryBuilder::for(Employee::query()->with(['department:id,name,code', 'designation:id,name,department_id']))
            ->allowedFilters(
                AllowedFilter::exact('department_id'),
                AllowedFilter::exact('designation_id'),
                AllowedFilter::exact('employment_status'),
                AllowedFilter::exact('employment_type'),
                AllowedFilter::callback('is_instructor', function (Builder $query, mixed $value): void {
                    $query->where('is_instructor', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
                AllowedFilter::callback('date_from', fn (Builder $query, mixed $value) => $query->where('joining_date', '>=', (string) $value)),
                AllowedFilter::callback('date_to', fn (Builder $query, mixed $value) => $query->where('joining_date', '<=', (string) $value)),
            )
            ->allowedIncludes('department', 'designation', 'user')
            ->allowedSorts('employee_code', 'name', 'joining_date', 'employment_status', 'created_at')
            ->defaultSort('name')
            ->search($search);
    }

    /** @return LengthAwarePaginator<int, Employee> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($search)->paginate($perPage)->withQueryString();
    }

    /**
     * Active employees for select boxes (max 50), optionally instructors only.
     *
     * @return Collection<int, Employee>
     */
    public function options(?string $search, bool $instructorsOnly): Collection
    {
        return Employee::query()
            ->with('designation:id,name')
            ->active()
            ->when($instructorsOnly, fn (Builder $query) => $query->where('is_instructor', true))
            ->search($search)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'employee_code', 'name', 'department_id', 'designation_id', 'is_instructor']);
    }

    /** @param  array<string, mixed>  $data  validated employee attributes (no employee_code) */
    public function create(array $data): Employee
    {
        $employee = DB::transaction(function () use ($data): Employee {
            $employee = $this->maskSensitiveAuditValues(new Employee);
            $employee->fill($data);
            $employee->employee_code = $this->numbers->next('employee');
            $employee->save();

            return $employee;
        }, 3);

        return $this->loadDetails($employee);
    }

    /** @param  array<string, mixed>  $data  validated subset of the employee attributes */
    public function update(Employee $employee, array $data): Employee
    {
        DB::transaction(function () use ($employee, $data): void {
            $this->maskSensitiveAuditValues($employee)->fill($data)->save();
        }, 3);

        return $this->loadDetails($employee);
    }

    /**
     * Soft-deletes the employee. Refused (409) while they teach a running or
     * upcoming batch or are the instructor/coordinator of an active course.
     * The linked login is released so it can be linked to another employee.
     */
    public function delete(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();

            $blockers = $this->deletionBlockers($locked);
            if ($blockers !== []) {
                throw new BusinessRuleException(
                    'This employee cannot be deleted because they '.implode(' and ', $blockers).'. Reassign them first or mark the employee as resigned.',
                    409,
                    [],
                    'employee_in_use',
                );
            }

            $this->maskSensitiveAuditValues($locked);
            if ($locked->user_id !== null) {
                $locked->user_id = null;
                $locked->save();
            }

            $locked->delete();
        }, 3);
    }

    /** Stores (or replaces) the employee's photo on the private disk. */
    public function storePhoto(Employee $employee, UploadedFile $file): Employee
    {
        $previous = $employee->photo_path;
        $stored = $this->files->store($file, self::PHOTO_DIRECTORY, self::PHOTO_DISK);

        try {
            DB::transaction(function () use ($employee, $stored, $previous): void {
                $this->maskSensitiveAuditValues($employee)->forceFill(['photo_path' => $stored['path']])->save();

                $this->audit->log('employee.photo_updated', $employee, ['has_photo' => $previous !== null], ['has_photo' => true], [
                    'original_name' => $stored['original_name'],
                    'mime_type' => $stored['mime_type'],
                    'size_bytes' => $stored['size_bytes'],
                ]);
            }, 3);
        } catch (Throwable $e) {
            $this->files->delete($stored['path'], self::PHOTO_DISK);

            throw $e;
        }

        if ($previous !== null && $previous !== $stored['path']) {
            $this->files->delete($previous, self::PHOTO_DISK);
        }

        return $this->loadDetails($employee);
    }

    /** Inline (preview) response for the employee's photo; 404 when there is none. */
    public function photoResponse(Employee $employee): StreamedResponse
    {
        if (blank($employee->photo_path)) {
            throw new NotFoundHttpException('This employee has no photo.');
        }

        $extension = pathinfo($employee->photo_path, PATHINFO_EXTENSION);

        return $this->files->inline($employee->photo_path, $employee->employee_code.($extension !== '' ? '.'.$extension : ''), self::PHOTO_DISK);
    }

    /**
     * Courses this employee is the default instructor of.
     *
     * @return Collection<int, Course>
     */
    public function courses(Employee $employee): Collection
    {
        return Course::query()
            ->where('instructor_id', $employee->getKey())
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'status', 'instructor_id', 'coordinator_id']);
    }

    /**
     * Makes the employee the instructor of exactly the given courses: listed
     * courses get courses.instructor_id = employee (taking them over from any
     * other instructor); courses previously assigned to the employee but not
     * listed are cleared. The employee must be an active instructor and newly
     * assigned courses must not be archived.
     *
     * @param  list<int>  $courseIds
     * @return Collection<int, Course>
     */
    public function syncCourses(Employee $employee, array $courseIds): Collection
    {
        DB::transaction(function () use ($employee, $courseIds): void {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->employment_status !== EmploymentStatus::Active || ! $locked->is_instructor) {
                throw new BusinessRuleException(
                    'Only active employees marked as instructors can be assigned to courses.',
                    422,
                    [],
                    'not_an_active_instructor',
                );
            }

            $courseIds = array_values(array_unique(array_map('intval', $courseIds)));
            $current = Course::query()->where('instructor_id', $locked->getKey())->lockForUpdate()->orderBy('id')->get();
            $targets = Course::query()->whereKey($courseIds)->lockForUpdate()->orderBy('id')->get()->keyBy('id');

            $errors = [];
            foreach ($courseIds as $index => $courseId) {
                $course = $targets->get($courseId);
                if ($course === null) {
                    $errors["course_ids.{$index}"] = ['The selected course does not exist.'];
                } elseif ($course->status === CourseStatus::Archived && (int) $course->instructor_id !== (int) $locked->getKey()) {
                    $errors["course_ids.{$index}"] = ["The course {$course->code} is archived and cannot be assigned."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some courses cannot be assigned to this instructor.', 422, $errors);
            }

            $added = [];
            $reassignedFrom = [];
            foreach ($targets as $course) {
                if ((int) $course->instructor_id === (int) $locked->getKey()) {
                    continue;
                }

                if ($course->instructor_id !== null) {
                    $reassignedFrom[(string) $course->getKey()] = (int) $course->instructor_id;
                }

                $course->instructor_id = $locked->getKey();
                $course->save();
                $added[] = (int) $course->getKey();
            }

            $removed = [];
            foreach ($current as $course) {
                if (in_array((int) $course->getKey(), $courseIds, true)) {
                    continue;
                }

                $course->instructor_id = null;
                $course->save();
                $removed[] = (int) $course->getKey();
            }

            $before = $current->pluck('id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
            $after = collect($courseIds)->sort()->values()->all();

            if ($added !== [] || $removed !== []) {
                $this->audit->log('employee.courses_updated', $locked, ['course_ids' => $before], ['course_ids' => $after], [
                    'added' => $added,
                    'removed' => $removed,
                    'reassigned_from' => $reassignedFrom,
                ]);
            }
        }, 3);

        return $this->courses($employee);
    }

    /**
     * XLSX/PDF export of the filtered list. Salary columns are included only
     * when the caller may see sensitive data; bank details and the national ID
     * are never exported.
     *
     * @param  array<string, mixed>  $filters  the request's filter[] values (already validated)
     */
    public function export(?string $search, array $filters, string $format, bool $includeSalary): Response
    {
        $employees = $this->query($search)
            ->limit(ExportResponder::maxRows($format) + 1)
            ->get();

        $columns = [
            ['key' => 'employee_code', 'label' => 'Code'],
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'department', 'label' => 'Department'],
            ['key' => 'designation', 'label' => 'Designation'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'employment_type', 'label' => 'Type'],
            ['key' => 'employment_status', 'label' => 'Status'],
            ['key' => 'is_instructor', 'label' => 'Instructor'],
            ['key' => 'joining_date', 'label' => 'Joining Date', 'format' => 'date'],
        ];
        if ($includeSalary) {
            $columns[] = ['key' => 'salary_type', 'label' => 'Salary Type'];
            $columns[] = ['key' => 'basic_salary', 'label' => 'Basic Salary', 'format' => 'money'];
        }

        $rows = $employees->map(fn (Employee $employee): array => [
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'department' => $employee->department?->name,
            'designation' => $employee->designation?->name,
            'phone' => $employee->phone,
            'email' => $employee->email,
            'employment_type' => $employee->employment_type->label(),
            'employment_status' => $employee->employment_status->label(),
            'is_instructor' => $employee->is_instructor,
            'joining_date' => $employee->joining_date?->toDateString(),
            'salary_type' => $employee->salary_type->label(),
            'basic_salary' => $employee->basic_salary,
        ]);

        return ExportResponder::download($format, 'Employees', $columns, $rows, [
            'filters' => $this->describeFilters($search, $filters),
        ]);
    }

    /**
     * Human-readable reasons that block deleting the employee.
     *
     * @return list<string>
     */
    public function deletionBlockers(Employee $employee): array
    {
        $blockers = [];

        $batches = Batch::query()->where('instructor_id', $employee->getKey())->active()->count();
        if ($batches > 0) {
            $blockers[] = "teach {$batches} running or upcoming batch(es)";
        }

        $courses = Course::query()
            ->active()
            ->where(fn (Builder $query) => $query
                ->where('instructor_id', $employee->getKey())
                ->orWhere('coordinator_id', $employee->getKey()))
            ->count();
        if ($courses > 0) {
            $blockers[] = "are the instructor or coordinator of {$courses} active course(s)";
        }

        return $blockers;
    }

    /**
     * Salary type, basic salary and bank name are not hidden attributes of the
     * model, so they would be written to the audit trail in clear text; hiding
     * them on this instance makes the Auditable trait mask them like the
     * encrypted national ID and bank account number.
     */
    public function maskSensitiveAuditValues(Employee $employee): Employee
    {
        return $employee->makeHidden(self::SENSITIVE_ATTRIBUTES);
    }

    private function loadDetails(Employee $employee): Employee
    {
        return $employee->load(['department:id,name,code', 'designation:id,name,department_id', 'user:id,name,email,status']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    private function describeFilters(?string $search, array $filters): array
    {
        $described = [];
        $dateFormat = (string) setting('date_format', 'd M Y');

        if (! empty($filters['department_id'])) {
            $described['Department'] = (string) Department::withTrashed()->whereKey((int) $filters['department_id'])->value('name');
        }
        if (! empty($filters['designation_id'])) {
            $described['Designation'] = (string) Designation::withTrashed()->whereKey((int) $filters['designation_id'])->value('name');
        }
        if (! empty($filters['employment_status'])) {
            $described['Status'] = EmploymentStatus::tryFrom((string) $filters['employment_status'])?->label() ?? '';
        }
        if (! empty($filters['employment_type'])) {
            $described['Type'] = EmploymentType::tryFrom((string) $filters['employment_type'])?->label() ?? '';
        }
        if (isset($filters['is_instructor']) && $filters['is_instructor'] !== '') {
            $described['Instructors'] = filter_var($filters['is_instructor'], FILTER_VALIDATE_BOOLEAN) ? 'Only instructors' : 'Excluding instructors';
        }
        if (! empty($filters['date_from'])) {
            $described['Joined from'] = CarbonImmutable::parse((string) $filters['date_from'])->format($dateFormat);
        }
        if (! empty($filters['date_to'])) {
            $described['Joined to'] = CarbonImmutable::parse((string) $filters['date_to'])->format($dateFormat);
        }
        if ($search !== null && $search !== '') {
            $described['Search'] = $search;
        }

        return $described;
    }
}
