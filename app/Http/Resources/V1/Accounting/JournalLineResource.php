<?php

namespace App\Http\Resources\V1\Accounting;

use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A debit or credit line of a journal voucher.
 *
 * @property JournalLine $resource
 */
class JournalLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = $this->resource;

        return [
            'id' => $line->id,
            'line_no' => $line->line_no,
            'account_id' => $line->account_id,
            'account' => $this->whenLoaded('account', fn () => $line->account === null ? null : [
                'id' => $line->account->id,
                'code' => $line->account->code,
                'name' => $line->account->name,
                'label' => $line->account->code.' · '.$line->account->name,
                'type' => $line->account->type->value,
                'sub_type' => $line->account->sub_type?->value,
            ]),
            'debit' => Money::of($line->debit),
            'credit' => Money::of($line->credit),
            'description' => $line->description,
            'student_id' => $line->student_id,
            'student' => $this->whenLoaded('student', fn () => $line->student === null ? null : [
                'id' => $line->student->id,
                'student_code' => $line->student->student_code,
                'name' => $line->student->name,
            ]),
        ];
    }
}
