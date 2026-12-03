<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessRuleException;
use App\Models\CourseCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Course category master data (course_categories.*). The slug is always derived
 * from the name and kept unique, including against soft-deleted categories
 * (the database unique index covers them too).
 */
class CourseCategoryService
{
    private const int SLUG_MAX_LENGTH = 120;

    /** @return LengthAwarePaginator<int, CourseCategory> */
    public function paginate(Request $request, ?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(CourseCategory::query()->withCount('courses'), $request)
            ->allowedFilters(
                AllowedFilter::callback('is_active', function (Builder $query, mixed $value): void {
                    $query->where('is_active', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
            )
            ->allowedSorts('name', 'created_at', AllowedSort::field('courses_count'))
            ->defaultSort('name')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Active categories for select boxes (max 50).
     *
     * @return Collection<int, CourseCategory>
     */
    public function options(?string $search): Collection
    {
        return CourseCategory::query()
            ->active()
            ->search($search)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'slug']);
    }

    /**
     * @param  array{name: string, description: string|null, is_active: bool}  $data
     */
    public function create(array $data): CourseCategory
    {
        return DB::transaction(function () use ($data): CourseCategory {
            $category = CourseCategory::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'description' => $data['description'],
                'is_active' => $data['is_active'],
            ]);

            return $category->loadCount('courses');
        });
    }

    /**
     * Renaming a category regenerates its slug.
     *
     * @param  array{name: string, description: string|null, is_active: bool}  $data
     */
    public function update(CourseCategory $category, array $data): CourseCategory
    {
        return DB::transaction(function () use ($category, $data): CourseCategory {
            $attributes = [
                'name' => $data['name'],
                'description' => $data['description'],
                'is_active' => $data['is_active'],
            ];

            if ($category->name !== $data['name']) {
                $attributes['slug'] = $this->uniqueSlug($data['name'], $category->getKey());
            }

            $category->fill($attributes)->save();

            return $category->loadCount('courses');
        });
    }

    /** Soft delete; refused while courses still belong to the category. */
    public function delete(CourseCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $courses = $category->courses()->count();
            if ($courses > 0) {
                throw new BusinessRuleException(
                    "This category has {$courses} ".Str::plural('course', $courses).'. Move them to another category or deactivate the category instead.',
                    409,
                    [],
                    'category_has_courses',
                );
            }

            $category->delete();
        });
    }

    /** Slug of the name, suffixed -2, -3, … until unique (soft-deleted rows included). */
    public function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'category';
        }
        $base = rtrim(Str::limit($base, self::SLUG_MAX_LENGTH, ''), '-');

        $slug = $base;
        for ($suffix = 2; $this->slugTaken($slug, $ignoreId); $suffix++) {
            $tail = '-'.$suffix;
            $slug = rtrim(Str::limit($base, self::SLUG_MAX_LENGTH - strlen($tail), ''), '-').$tail;
        }

        return $slug;
    }

    private function slugTaken(string $slug, ?int $ignoreId): bool
    {
        return CourseCategory::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }
}
