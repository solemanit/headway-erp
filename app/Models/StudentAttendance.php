<?php

namespace App\Models;

use App\Enums\StudentAttendanceStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\StudentAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student's attendance in a batch on a date (unique per batch, student and date).
 *
 * @property int $id
 * @property int $batch_id
 * @property int $enrollment_id
 * @property int $student_id
 * @property CarbonImmutable $attendance_date
 * @property StudentAttendanceStatus $status
 * @property string|null $remarks
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class StudentAttendance extends Model
{
    /** @use HasFactory<StudentAttendanceFactory> */
    use Auditable, HasFactory, NormalizesDateColumns;

    protected $fillable = ['batch_id', 'enrollment_id', 'student_id', 'attendance_date', 'status', 'remarks', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'status' => StudentAttendanceStatus::class,
        ];
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
