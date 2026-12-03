<?php

namespace App\Http\Requests\Api\V1\Academic;

/** PUT /api/v1/course-categories/{course_category} — {name, description?, is_active?} (renaming regenerates the slug) */
class UpdateCourseCategoryRequest extends CourseCategoryRequest {}
