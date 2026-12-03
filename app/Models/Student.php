<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $student_code
 * @property string $name
 * @property string|null $father_name
 * @property string|null $mother_name
 * @property string $phone
 * @property string|null $alt_phone
 * @property string|null $email
 * @property Gender $gender
 * @property CarbonImmutable|null $date_of_birth
 * @property string|null $present_address
 * @property string|null $permanent_address
 * @property string|null $photo_path
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $emergency_contact_relation
 * @property CarbonImmutable $registration_date
 * @property StudentStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    protected $fillable = [
        'student_code', 'name', 'father_name', 'mother_name', 'phone', 'alt_phone', 'email', 'gender',
        'date_of_birth', 'present_address', 'permanent_address', 'photo_path', 'emergency_contact_name',
        'emergency_contact_phone', 'emergency_contact_relation', 'registration_date', 'status', 'notes',
        'created_by', 'updated_by',
    ];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'date_of_birth' => 'date',
            'registration_date' => 'date',
            'status' => StudentStatus::class,
        ];
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Installment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class);
    }

    /** @return HasMany<StudentAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
    }

    /** @return HasMany<PaymentReminder, $this> */
    public function paymentReminders(): HasMany
    {
        return $this->hasMany(PaymentReminder::class);
    }

    /**
     * Ledger lines tagged with this student (accounts receivable sub-ledger).
     *
     * @return HasMany<JournalLine, $this>
     */
    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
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

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), StudentStatus::Active->value);
    }

    /**
     * Matches student code, name, phone or email.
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
            ->where($q->qualifyColumn('student_code'), 'like', $like)
            ->orWhere($q->qualifyColumn('name'), 'like', $like)
            ->orWhere($q->qualifyColumn('phone'), 'like', $like)
            ->orWhere($q->qualifyColumn('email'), 'like', $like));
    }
}
