<?php

namespace App\Http\Resources\V1\Academic;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\StudentAttendance;
use App\Services\Academic\BatchService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A batch with its course, instructor, seat usage and allowed status changes.
 *
 * @property Batch $resource
 */
class BatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $batch = $this->resource;
        $user = $request->user();
        $counted = array_key_exists('active_enrollments_count', $batch->getAttributes());

        return [
            'id' => $batch->id,
            'code' => $batch->code,
            'name' => $batch->name,
            'course_id' => $batch->course_id,
            'course' => $this->whenLoaded('course', fn () => $batch->course === null ? null : [
                'id' => $batch->course->id,
                'code' => $batch->course->code,
                'name' => $batch->course->name,
                'status' => $batch->course->status->value,
                'status_label' => $batch->course->status->label(),
            ]),
            'instructor_id' => $batch->instructor_id,
            'instructor' => $this->whenLoaded('instructor', fn () => $batch->instructor === null ? null : [
                'id' => $batch->instructor->id,
                'employee_code' => $batch->instructor->employee_code,
                'name' => $batch->instructor->name,
            ]),
            'start_date' => $batch->start_date?->toDateString(),
            'end_date' => $batch->end_date?->toDateString(),
            'class_days' => $batch->class_days ?? [],
            'start_time' => self::time($batch->start_time),
            'end_time' => self::time($batch->end_time),
            'room' => $batch->room,
            'capacity' => $batch->capacity,
            'active_enrollments_count' => $this->when($counted, fn () => $batch->occupiedSeats()),
            'available_seats' => $this->when($counted, fn () => $batch->availableSeats()),
            'status' => $batch->status->value,
            'status_label' => $batch->status->label(),
            'allowed_transitions' => array_map(
                fn (BatchStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                BatchService::allowedTransitions($batch->status),
            ),
            'notes' => $batch->notes,
            'created_at' => $batch->created_at?->toIso8601String(),
            'updated_at' => $batch->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $user->can('update', $batch),
                'delete' => $user->can('delete', $batch),
                'change_status' => $user->can('changeStatus', $batch),
                'manage_students' => $user->can('manageStudents', $batch),
                'view_attendance' => $user->can('viewBatch', [StudentAttendance::class, $batch]),
                'take_attendance' => in_array($batch->status, [BatchStatus::Running, BatchStatus::Completed], true)
                    && $user->can('record', [StudentAttendance::class, $batch, CarbonImmutable::today()]),
            ]),
        ];
    }

    /** "09:30:00" → "09:30". */
    public static function time(?string $time): ?string
    {
        return $time === null || $time === '' ? null : substr($time, 0, 5);
    }
}
