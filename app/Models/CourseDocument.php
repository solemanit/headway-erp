<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\CourseDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file attached to a course (stored privately on the `local` disk and served
 * only through authorized endpoints — never expose `file_path`).
 *
 * @property int $id
 * @property int $course_id
 * @property int|null $course_module_id
 * @property string $title
 * @property string|null $description
 * @property string $file_path
 * @property string $original_name
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 * @property int $version
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class CourseDocument extends Model
{
    /** @use HasFactory<CourseDocumentFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'course_id', 'course_module_id', 'title', 'description', 'file_path', 'original_name',
        'mime_type', 'extension', 'size_bytes', 'version', 'uploaded_by',
    ];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<CourseModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
