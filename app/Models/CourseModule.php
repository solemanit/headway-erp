<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\CourseModuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property string|null $description
 * @property int $sort_order
 * @property string|null $duration_hours
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CourseModule extends Model
{
    /** @use HasFactory<CourseModuleFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['course_id', 'title', 'description', 'sort_order', 'duration_hours'];

    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'duration_hours' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<CourseDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CourseDocument::class);
    }
}
