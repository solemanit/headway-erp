<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Counter row for document numbers (e.g. key "invoice:2026").
 * Only App\Services\Numbering\DocumentNumberService reads or writes it,
 * always under a row lock inside a transaction.
 *
 * @property int $id
 * @property string $key
 * @property int $last_number
 */
class NumberSequence extends Model
{
    protected $fillable = ['key', 'last_number'];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
