<?php

namespace App\Http\Requests\Api\V1\Academic\Concerns;

/**
 * Multipart forms send booleans as strings. Accept "true"/"false", "on"/"off"
 * and "yes"/"no" in addition to the 1/0 accepted by the `boolean` rule.
 */
trait NormalizesBooleanInput
{
    /** @param  list<string>  $keys */
    protected function normalizeBooleans(array $keys): void
    {
        $normalized = [];

        foreach ($keys as $key) {
            $value = $this->input($key);
            if (! is_string($value)) {
                continue;
            }

            $boolean = match (strtolower(trim($value))) {
                'true', 'on', 'yes' => true,
                'false', 'off', 'no' => false,
                default => null,
            };

            if ($boolean !== null) {
                $normalized[$key] = $boolean;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }
}
