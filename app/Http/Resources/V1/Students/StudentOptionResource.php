<?php

namespace App\Http\Resources\V1\Students;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option for a student: {id, label: "HIT-2026-00001 · Name · 01XXXXXXXXX", ...}.
 *
 * @property Student $resource
 */
class StudentOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $student = $this->resource;

        return [
            'id' => $student->id,
            'label' => implode(' · ', [$student->student_code, $student->name, $student->phone]),
            'student_code' => $student->student_code,
            'name' => $student->name,
            'phone' => $student->phone,
            'email' => $student->email,
        ];
    }
}
