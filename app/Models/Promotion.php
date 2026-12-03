<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Promotional discount code. `discount_type` is fixed|percentage; a null
 * `course_id` means the promotion applies to every discount-eligible course.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property DiscountType $discount_type
 * @property string $discount_value
 * @property int|null $course_id
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $max_uses
 * @property int $used_count
 * @property bool $is_active
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    protected $fillable = [
        'code', 'name', 'description', 'discount_type', 'discount_value', 'course_id',
        'starts_at', 'ends_at', 'max_uses', 'used_count', 'is_active', 'created_by',
    ];

    protected $attributes = [
        'used_count' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasRemainingUses(): bool
    {
        return $this->max_uses === null || $this->used_count < $this->max_uses;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Active promotions valid on the given date (default today) with uses left.
     * Course applicability is a separate concern: see forCourse().
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function available(Builder $query, ?CarbonInterface $on = null): void
    {
        $date = ($on ?? today())->toDateString();

        $query->where($query->qualifyColumn('is_active'), true)
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('starts_at'))->orWhere($q->qualifyColumn('starts_at'), '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('ends_at'))->orWhere($q->qualifyColumn('ends_at'), '>=', $date))
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('max_uses'))->orWhereColumn($q->qualifyColumn('used_count'), '<', $q->qualifyColumn('max_uses')));
    }

    /**
     * Promotions applicable to a course: those for that course plus course-agnostic ones.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forCourse(Builder $query, int $courseId): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNull($q->qualifyColumn('course_id'))
            ->orWhere($q->qualifyColumn('course_id'), $courseId));
    }

    /** @param  Builder<self>  $query */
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
