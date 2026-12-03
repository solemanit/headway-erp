<?php

namespace App\Http\Resources\V1\Students;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the student's payment history (completed and voided payments).
 *
 * @property Payment $resource
 */
class StudentPaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payment = $this->resource;
        $invoice = $payment->relationLoaded('invoice') ? $payment->invoice : null;
        $course = $invoice !== null && $invoice->relationLoaded('course') ? $invoice->course : null;

        return [
            'id' => $payment->id,
            'receipt_no' => $payment->receipt_no,
            'transaction_ref' => $payment->transaction_ref,
            'payment_date' => $payment->payment_date->toDateString(),
            'amount' => Money::of($payment->amount),
            'payment_method' => $payment->payment_method->value,
            'payment_method_label' => $payment->payment_method->label(),
            'method_reference' => $payment->method_reference,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $invoice !== null ? [
                'id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
            ] : null),
            'course' => $this->when($invoice !== null && $invoice->relationLoaded('course'), fn (): ?array => $course !== null ? [
                'id' => $course->id,
                'code' => $course->code,
                'name' => $course->name,
            ] : null),
            'voided_at' => $payment->voided_at?->toIso8601String(),
            'void_reason' => $payment->void_reason,
        ];
    }
}
