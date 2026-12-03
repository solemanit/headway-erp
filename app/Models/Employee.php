<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\SalaryType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Staff member. `national_id` and `bank_account_no` are encrypted at rest and
 * hidden from array/JSON serialization (and masked in the audit trail); read
 * them explicitly as attributes where an authorized view needs them.
 *
 * @property int $id
 * @property string $employee_code
 * @property int|null $user_id
 * @property int|null $department_id
 * @property int|null $designation_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property Gender|null $gender
 * @property CarbonImmutable|null $date_of_birth
 * @property string|null $national_id
 * @property string|null $address
 * @property string|null $photo_path
 * @property CarbonImmutable|null $joining_date
 * @property EmploymentType $employment_type
 * @property EmploymentStatus $employment_status
 * @property bool $is_instructor
 * @property SalaryType $salary_type
 * @property string $basic_salary
 * @property string|null $bank_name
 * @property string|null $bank_account_no
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    protected $fillable = [
        'employee_code', 'user_id', 'department_id', 'designation_id', 'name', 'email', 'phone',
        'gender', 'date_of_birth', 'national_id', 'address', 'photo_path', 'joining_date',
        'employment_type', 'employment_status', 'is_instructor', 'salary_type', 'basic_salary',
        'bank_name', 'bank_account_no', 'notes', 'created_by', 'updated_by',
    ];

    protected $hidden = ['national_id', 'bank_account_no'];

    /** Payroll details are recorded as "********" in the audit trail. */
    protected array $auditMasked = ['basic_salary', 'salary_type', 'bank_name'];

    protected $attributes = [
        'employment_type' => 'full_time',
        'employment_status' => 'active',
        'is_instructor' => false,
        'salary_type' => 'monthly',
        'basic_salary' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'date_of_birth' => 'date',
            'national_id' => 'encrypted',
            'joining_date' => 'date',
            'employment_type' => EmploymentType::class,
            'employment_status' => EmploymentStatus::class,
            'is_instructor' => 'boolean',
            'salary_type' => SalaryType::class,
            'basic_salary' => 'decimal:2',
            'bank_account_no' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Designation, $this> */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /**
     * Courses where this employee is the default instructor.
     *
     * @return HasMany<Course, $this>
     */
    public function coursesAsInstructor(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /** @return HasMany<Course, $this> */
    public function coordinatedCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'coordinator_id');
    }

    /**
     * Batches this employee teaches.
     *
     * @return HasMany<Batch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'instructor_id');
    }

    /**
     * Enrollments assigned to this employee as instructor.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function instructedEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'instructor_id');
    }

    /** @return HasMany<EmployeeAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(EmployeeAttendance::class);
    }

    /**
     * Expenses incurred by / on behalf of this employee.
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Currently employed (employment_status = active).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('employment_status'), EmploymentStatus::Active->value);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function instructors(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_instructor'), true);
    }

    /**
     * Matches employee code, name, phone or email.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';
        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('employee_code'), 'like', $like)
            ->orWhere($q->qualifyColumn('name'), 'like', $like)
            ->orWhere($q->qualifyColumn('phone'), 'like', $like)
            ->orWhere($q->qualifyColumn('email'), 'like', $like));
    }
}
