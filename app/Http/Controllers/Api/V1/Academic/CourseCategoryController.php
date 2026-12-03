<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\IndexCourseCategoriesRequest;
use App\Http\Requests\Api\V1\Academic\StoreCourseCategoryRequest;
use App\Http\Requests\Api\V1\Academic\UpdateCourseCategoryRequest;
use App\Http\Resources\V1\Academic\CourseCategoryOptionResource;
use App\Http\Resources\V1\Academic\CourseCategoryResource;
use App\Models\CourseCategory;
use App\Services\Academic\CourseCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseCategoryController extends ApiController
{
    public function __construct(private readonly CourseCategoryService $categories) {}

    /** GET /course-categories?search=&filter[is_active]=&sort=&per_page= */
    public function index(IndexCourseCategoriesRequest $request): JsonResponse
    {
        $this->authorize('viewAny', CourseCategory::class);

        $search = trim($request->string('search')->toString());
        $categories = $this->categories->paginate($request, $search === '' ? null : $search, $this->perPage());

        return $this->paginated(CourseCategoryResource::collection($categories));
    }

    /** GET /course-categories/options?search= */
    public function options(Request $request): JsonResponse
    {
        $this->authorize('options', CourseCategory::class);

        $search = $request->string('search')->trim()->limit(100, '')->toString();

        return $this->success(
            $this->categories->options($search)->toBase()->map(fn (CourseCategory $category) => new CourseCategoryOptionResource($category)),
        );
    }

    /** POST /course-categories */
    public function store(StoreCourseCategoryRequest $request): JsonResponse
    {
        $this->authorize('create', CourseCategory::class);

        $category = $this->categories->create($request->categoryData());

        return $this->created(new CourseCategoryResource($category), 'Course category created successfully.');
    }

    /** GET /course-categories/{course_category} */
    public function show(CourseCategory $courseCategory): JsonResponse
    {
        $this->authorize('view', $courseCategory);

        return $this->success(new CourseCategoryResource($courseCategory->loadCount('courses')));
    }

    /** PUT /course-categories/{course_category} */
    public function update(UpdateCourseCategoryRequest $request, CourseCategory $courseCategory): JsonResponse
    {
        $this->authorize('update', $courseCategory);

        $category = $this->categories->update($courseCategory, $request->categoryData());

        return $this->success(new CourseCategoryResource($category), 'Course category updated successfully.');
    }

    /** DELETE /course-categories/{course_category} — soft delete; 409 while it still has courses. */
    public function destroy(CourseCategory $courseCategory): JsonResponse
    {
        $this->authorize('delete', $courseCategory);

        $this->categories->delete($courseCategory);

        return $this->message('Course category deleted.');
    }
}
