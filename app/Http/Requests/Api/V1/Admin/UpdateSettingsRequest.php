<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\Setting;
use App\Services\Settings\SettingsService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PUT /settings — partial update. The body is a flat object of setting keys,
 * each validated with the rules defined in config/erp.php. Unknown keys are
 * rejected; file settings (logo) can only be cleared here (null), uploads go
 * through their dedicated endpoint.
 */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->definitions() as $key => $definition) {
            if ($definition['type'] === Setting::TYPE_FILE) {
                $rules[$key] = ['sometimes', 'nullable', $this->fileCanOnlyBeCleared($definition['label'] ?? $key)];

                continue;
            }

            $keyRules = ['sometimes', ...($definition['rules'] ?? [])];
            if (isset($definition['options']) && $definition['type'] === Setting::TYPE_STRING) {
                $keyRules[] = Rule::in(array_column($definition['options'], 'value'));
            }
            $rules[$key] = $keyRules;

            if (isset($definition['item_rules'])) {
                $rules[$key.'.*'] = $definition['item_rules'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [];
        foreach ($this->definitions() as $key => $definition) {
            $label = strtolower($definition['label'] ?? $key);
            $attributes[$key] = $label;
            $attributes[$key.'.*'] = $label.' item';
        }

        return $attributes;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'payment_method_accounts.*.exists' => 'The account :input does not exist, is inactive or is a group account.',
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $keys = array_keys($this->getInputSource()->all());

                if ($keys === []) {
                    $validator->errors()->add('settings', 'Provide at least one setting to update.');

                    return;
                }

                foreach (array_diff($keys, array_keys($this->definitions())) as $unknown) {
                    $validator->errors()->add((string) $unknown, "The setting [{$unknown}] does not exist.");
                }
            },
        ];
    }

    /**
     * Validated settings keyed by setting key.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->safe()->only(array_keys($this->definitions()));
    }

    /** @return array<string, array<string, mixed>> */
    private function definitions(): array
    {
        return app(SettingsService::class)->definitions();
    }

    private function fileCanOnlyBeCleared(string $label): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($label): void {
            if ($value !== null) {
                $fail("The {$label} can only be removed here (send null); upload a new file through its upload endpoint.");
            }
        };
    }
}
