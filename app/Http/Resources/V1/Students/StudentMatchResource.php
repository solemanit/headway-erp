<?php

namespace App\Http\Resources\V1\Students;

use App\Services\Students\StudentMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A possible duplicate of the student being registered: who it is, what
 * matched (phone / email / name) and whether it is a strong match (same name
 * and phone — registration then needs confirm_duplicate).
 *
 * @property StudentMatch $resource
 */
class StudentMatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $student = $this->resource->student;

        return [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'name' => $student->name,
            'father_name' => $student->father_name,
            'phone' => $student->phone,
            'email' => $student->email,
            'status' => $student->status->value,
            'status_label' => $student->status->label(),
            'registration_date' => $student->registration_date->toDateString(),
            'photo_url' => StudentResource::photoUrl($student),
            'matched_on' => $this->resource->matchedOn,
            'is_strong' => $this->resource->isStrong(),
        ];
    }
}
