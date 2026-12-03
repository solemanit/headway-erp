<?php

namespace App\Models;

use App\Enums\EmployeeAttendanceStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeAttendanceFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's attendance on a date (unique per employee and date). Times are stored as H:i:s.
 *
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $attendance_date
 * @property EmployeeAttendanceStatus $status
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string|null $remarks
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class EmployeeAttendance extends Model
{
    /** @use HasFactory<EmployeeAttendanceFactory> */
    use Auditable, HasFactory, NormalizesDateColumns;

    protected $fillable = ['employee_id', 'attendance_date', 'status', 'check_in', 'check_out', 'remarks', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'status' => EmployeeAttendanceStatus::class,
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return Attribute<string|null, string|null> */
    protected function checkIn(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => self::normalizeTime($value));
    }

    /** @return Attribute<string|null, string|null> */
    protected function checkOut(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => self::normalizeTime($value));
    }

    private static function normalizeTime(?string $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse($value)->format('H:i:s');
    }
}
