<?php

namespace App\Http\Requests\Api\V1\Accounting;

/**
 * PUT /api/v1/journal-entries/{entry} — replaces the header and all lines of a
 * manual draft (same payload as creation; "post" is ignored — use the post endpoint).
 */
class UpdateJournalEntryRequest extends StoreJournalEntryRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['post']);

        return $rules;
    }

    public function postsImmediately(): bool
    {
        return false;
    }
}
