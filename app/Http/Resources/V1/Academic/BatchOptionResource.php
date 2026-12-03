<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\Batch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option: {id, label: "WEB-1001-B01 · Morning Batch (12 seats left)", code,
 * name, course_id, course_code, status, capacity, available_seats, instructor_id}.
 * Expects `active_enrollments_count` to be loaded (withCount).
 *
 * @property Batch $resource
 */
class BatchOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $batch = $this->resource;
        $available = $batch->availableSeats();

        $label = $batch->code.' · '.$batch->name;
        if ($batch->isOpen()) {
            $label .= $available === 0 ? ' (full)' : " ({$available} ".($available === 1 ? 'seat' : 'seats').' left)';
        }

        return [
            'id' => $batch->id,
            'label' => $label,
            'code' => $batch->code,
            'name' => $batch->name,
            'course_id' => $batch->course_id,
            'course_code' => $batch->relationLoaded('course') ? $batch->course?->code : null,
            'status' => $batch->status->value,
            'status_label' => $batch->status->label(),
            'capacity' => $batch->capacity,
            'available_seats' => $available,
            'instructor_id' => $batch->instructor_id,
            'start_date' => $batch->start_date?->toDateString(),
        ];
    }
}
