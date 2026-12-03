<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Inserts every setting defined in config/erp.php with its default value.
 * Idempotent: existing values are never overwritten; only the metadata of
 * existing rows (group, type, is_public) is kept in sync with the config.
 */
class SettingsSeeder extends Seeder
{
    public function run(SettingsService $settings): void
    {
        DB::transaction(function () use ($settings): void {
            $existing = Setting::query()->pluck('key')->flip();
            $now = now();

            foreach ($settings->definitions() as $key => $definition) {
                $metadata = [
                    'group' => $definition['group'],
                    'type' => $definition['type'],
                    'is_public' => (bool) ($definition['is_public'] ?? false),
                ];

                if ($existing->has($key)) {
                    Setting::query()->where('key', $key)->update($metadata + ['updated_at' => $now]);

                    continue;
                }

                Setting::query()->insert($metadata + [
                    'key' => $key,
                    'value' => $settings->encode($settings->get($key), $definition['type']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $settings->flush();
    }
}
