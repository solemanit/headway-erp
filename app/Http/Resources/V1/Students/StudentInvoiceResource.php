<?php

namespace App\Http\Resources\V1\Students;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the student's invoice history.
 *
 * @property Invoice $resource
 */
class StudentInvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;

        return [
            'id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'invoice_date' => $invoice->invoice_date->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'enrollment' => $this->whenLoaded('enrollment', fn (): ?array => $invoice->enrollment !== null ? [
                'id' => $invoice->enrollment->id,
                'enrollment_no' => $invoice->enrollment->enrollment_no,
            ] : null),
            'course' => $this->whenLoaded('course', fn (): ?array => $invoice->course !== null ? [
                'id' => $invoice->course->id,
                'code' => $invoice->course->code,
                'name' => $invoice->course->name,
            ] : null),
            'total_amount' => Money::of($invoice->total_amount),
            'paid_amount' => Money::of($invoice->paid_amount),
            'balance_due' => Money::of($invoice->balance_due),
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'is_overdue' => (bool) $invoice->is_overdue,
        ];
    }
}
