<?php

namespace App\Models;

use App\Enums\CourseStatus;
use App\Enums\DurationUnit;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * @property-read string|null $thumbnail_url Public URL of the thumbnail (public disk), or null.
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $course_category_id
 * @property string|null $description
 * @property int $duration
 * @property DurationUnit $duration_unit
 * @property string $regular_fee
 * @property bool $is_discount_eligible
 * @property string|null $thumbnail_path
 * @property CourseStatus $status
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 * @property int|null $coordinator_id
 * @property int|null $instructor_id
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    protected $fillable = [
        'code', 'name', 'course_category_id', 'description', 'duration', 'duration_unit',
        'regular_fee', 'is_discount_eligible', 'thumbnail_path', 'status', 'start_date', 'end_date',
        'coordinator_id', 'instructor_id', 'archived_at', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'status' => 'draft',
        'is_discount_eligible' => true,
        'regular_fee' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'duration' => 'integer',
            'duration_unit' => DurationUnit::class,
            'regular_fee' => 'decimal:2',
            'is_discount_eligible' => 'boolean',
            'status' => CourseStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CourseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class, 'course_category_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'coordinator_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'instructor_id');
    }

    /** @return HasMany<CourseModule, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(CourseModule::class);
    }

    /** @return HasMany<CourseDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CourseDocument::class);
    }

    /** @return HasMany<Batch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Promotions restricted to this course (course-agnostic promotions have course_id = null).
     *
     * @return HasMany<Promotion, $this>
     */
    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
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

    /** @return Attribute<string|null, never> */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->thumbnail_path)
            ? Storage::disk('public')->url($this->thumbnail_path)
            : null);
    }

    public function isActive(): bool
    {
        return $this->status === CourseStatus::Active;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), CourseStatus::Active->value);
    }

    /**
     * Matches course code or name.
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
}
