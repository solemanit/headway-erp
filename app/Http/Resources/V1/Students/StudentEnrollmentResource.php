<?php

namespace App\Http\Resources\V1\Students;

use App\Models\Enrollment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the student's enrollment history with its invoice summary
 * (invoice is null while no invoice exists, e.g. a discount awaiting approval).
 *
 * @property Enrollment $resource
 */
class StudentEnrollmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $enrollment = $this->resource;

        return [
            'id' => $enrollment->id,
            'enrollment_no' => $enrollment->enrollment_no,
            'enrollment_date' => $enrollment->enrollment_date->toDateString(),
            'course' => $this->whenLoaded('course', fn (): ?array => $enrollment->course !== null ? [
                'id' => $enrollment->course->id,
                'code' => $enrollment->course->code,
                'name' => $enrollment->course->name,
            ] : null),
            'batch' => $this->whenLoaded('batch', fn (): ?array => $enrollment->batch !== null ? [
                'id' => $enrollment->batch->id,
                'code' => $enrollment->batch->code,
                'name' => $enrollment->batch->name,
            ] : null),
            'regular_fee' => Money::of($enrollment->regular_fee),
            'discount_type' => $enrollment->discount_type->value,
            'discount_type_label' => $enrollment->discount_type->label(),
            'discount_amount' => Money::of($enrollment->discount_amount),
            'final_fee' => Money::of($enrollment->final_fee),
            'payment_plan' => $enrollment->payment_plan->value,
            'payment_plan_label' => $enrollment->payment_plan->label(),
            'status' => $enrollment->status->value,
            'status_label' => $enrollment->status->label(),
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $enrollment->invoice !== null ? [
                'id' => $enrollment->invoice->id,
                'invoice_no' => $enrollment->invoice->invoice_no,
                'total_amount' => Money::of($enrollment->invoice->total_amount),
                'paid_amount' => Money::of($enrollment->invoice->paid_amount),
                'balance_due' => Money::of($enrollment->invoice->balance_due),
                'status' => $enrollment->invoice->status->value,
                'status_label' => $enrollment->invoice->status->label(),
            ] : null),
        ];
    }
}
