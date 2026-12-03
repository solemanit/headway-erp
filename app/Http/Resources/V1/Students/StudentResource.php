<?php

namespace App\Http\Resources\V1\Students;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student profile (list rows and the detail page).
 *
 * List rows carry enrollments_count, active_enrollments_count and total_due
 * when the query added them (StudentQueryService::withAggregates()); the
 * detail page adds `summary` via withSummary(). The photo is exposed only as
 * an authorized endpoint URL (photo_url), never as a storage path.
 *
 * @property Student $resource
 */
class StudentResource extends JsonResource
{
    /** @var array{enrollments_count: int, active_enrollments_count: int, total_billed: string, total_paid: string, total_due: string}|null */
    private ?array $summary = null;

    /**
     * @param  array{enrollments_count: int, active_enrollments_count: int, total_billed: string, total_paid: string, total_due: string}  $summary
     */
    public function withSummary(array $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $student = $this->resource;
        /** @var User|null $actor */
        $actor = $request->user();

        return [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'name' => $student->name,
            'father_name' => $student->father_name,
            'mother_name' => $student->mother_name,
            'phone' => $student->phone,
            'alt_phone' => $student->alt_phone,
            'email' => $student->email,
            'gender' => $student->gender->value,
            'gender_label' => $student->gender->label(),
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'age' => $student->date_of_birth !== null ? (int) $student->date_of_birth->diffInYears(today()) : null,
            'present_address' => $student->present_address,
            'permanent_address' => $student->permanent_address,
            'emergency_contact_name' => $student->emergency_contact_name,
            'emergency_contact_phone' => $student->emergency_contact_phone,
            'emergency_contact_relation' => $student->emergency_contact_relation,
            'registration_date' => $student->registration_date->toDateString(),
            'status' => $student->status->value,
            'status_label' => $student->status->label(),
            'notes' => $student->notes,
            'photo_url' => self::photoUrl($student),
            'enrollments_count' => $this->whenCounted('enrollments', fn (mixed $count): int => (int) $count),
            'active_enrollments_count' => $this->whenHas('active_enrollments_count', fn (mixed $count): int => (int) $count),
            'total_due' => $this->whenHas('total_due', fn (mixed $sum): string => Money::of($sum)),
            'summary' => $this->when($this->summary !== null, fn (): ?array => $this->summary),
            'created_by' => $this->whenLoaded('creator', fn (): ?array => self::userSummary($student->creator)),
            'updated_by' => $this->whenLoaded('updater', fn (): ?array => self::userSummary($student->updater)),
            'created_at' => $student->created_at?->toIso8601String(),
            'updated_at' => $student->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, fn (): array => $this->abilities($actor, $student)),
        ];
    }

    /** Authorized photo endpoint (students.view); the query string changes whenever the photo does. */
    public static function photoUrl(Student $student): ?string
    {
        if ($student->photo_path === null || $student->photo_path === '') {
            return null;
        }

        return route('api.v1.students.photo.show', [
            'student' => $student->getKey(),
            'v' => substr(sha1($student->photo_path), 0, 12),
        ]);
    }

    /** @return array<string, bool> */
    private function abilities(User $actor, Student $student): array
    {
        $enrollmentsCount = $this->summary['enrollments_count']
            ?? (array_key_exists('enrollments_count', $student->getAttributes()) ? (int) $student->getAttribute('enrollments_count') : null);

        return [
            'edit' => $actor->can('update', $student),
            'change_status' => $actor->can('changeStatus', $student),
            // Students with enrollment history are deactivated, never deleted.
            'delete' => $actor->can('delete', $student) && ($enrollmentsCount === null || $enrollmentsCount === 0),
            'print' => $actor->can('print', $student),
            'view_enrollments' => $actor->can('viewEnrollments', $student),
            'view_invoices' => $actor->can('viewInvoices', $student),
            'view_payments' => $actor->can('viewPayments', $student),
            'enroll' => $student->status === StudentStatus::Active && $actor->can('enrollments.create'),
        ];
    }

    /** @return array{id: int, name: string}|null */
    private static function userSummary(?User $user): ?array
    {
        return $user !== null ? ['id' => $user->id, 'name' => $user->name] : null;
    }
}
