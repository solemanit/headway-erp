<?php

namespace App\Http\Requests\Api\V1\Academic;

/** POST /api/v1/courses/{course}/modules — {title, description?, duration_hours?}; appended as the last module. */
class StoreCourseModuleRequest extends CourseModuleRequest {}
