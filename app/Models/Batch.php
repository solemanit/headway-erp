<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A scheduled class group of a course.
 *
 * Seats: only `active` enrollments occupy a seat. occupiedSeats() and
 * availableSeats() run one COUNT query per call unless the count was eager
 * loaded with `Batch::withCount('activeEnrollments')`, in which case they use
 * the loaded `active_enrollments_count` and run no query (use that for lists).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $course_id
 * @property int|null $instructor_id
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 * @property list<string>|null $class_days
 * @property string|null $start_time
 * @property string|null $end_time
 * @property string|null $room
 * @property int $capacity
 * @property BatchStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    protected $fillable = [
        'code', 'name', 'course_id', 'instructor_id', 'start_date', 'end_date', 'class_days',
        'start_time', 'end_time', 'room', 'capacity', 'status', 'notes', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'capacity' => 30,
        'status' => 'upcoming',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'class_days' => 'array',
            'capacity' => 'integer',
            'status' => BatchStatus::class,
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'instructor_id');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Enrollments occupying a seat in this batch.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function activeEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->where('status', EnrollmentStatus::Active->value);
    }

    /** @return HasMany<StudentAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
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

    /** Number of seats taken by active enrollments (see class docblock for query cost). */
    public function occupiedSeats(): int
    {
        if (array_key_exists('active_enrollments_count', $this->attributes)) {
            return (int) $this->attributes['active_enrollments_count'];
        }

        return $this->activeEnrollments()->count();
    }

    public function availableSeats(): int
    {
        return max(0, $this->capacity - $this->occupiedSeats());
    }

    public function hasAvailableSeats(int $seats = 1): bool
    {
        return $this->availableSeats() >= $seats;
    }

    /** Whether new enrollments may be placed in this batch (upcoming or running). */
    public function isOpen(): bool
    {
        return in_array($this->status, [BatchStatus::Upcoming, BatchStatus::Running], true);
    }

    /** @return Attribute<string|null, string|null> */
    protected function startTime(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => self::normalizeTime($value));
    }

    /** @return Attribute<string|null, string|null> */
    protected function endTime(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => self::normalizeTime($value));
    }

    /**
     * Open batches (upcoming or running) — the ones offered for enrollment.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [BatchStatus::Upcoming->value, BatchStatus::Running->value]);
    }

    /**
     * Matches batch code or name.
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
            ->where($q->qualifyColumn('code'), 'like', $like)
            ->orWhere($q->qualifyColumn('name'), 'like', $like));
    }

    /** Stores times uniformly as H:i:s (MySQL TIME format) whether given as "09:30" or "09:30:00". */
    private static function normalizeTime(?string $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse($value)->format('H:i:s');
    }
}
