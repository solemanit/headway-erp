<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Files\FileStorageService;
use App\Support\Money;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Typed access to system settings (docs/ARCHITECTURE.md §10).
 *
 * Definitions, types and defaults come from config('erp.settings'); stored
 * values live in the `settings` table. A key without a row resolves to its
 * configured default, so nothing needs to be seeded for the system (or a test)
 * to work. Stored rows are cached and the cache is invalidated on every write.
 *
 * Typed values: string => ?string, integer => ?int, decimal => ?string ("20.00"),
 * boolean => ?bool, json => ?array, file => ?string (path on the file's disk).
 */
class SettingsService
{
    public const CACHE_KEY = 'erp:settings';

    /** @var array<string, array{value: string|null, type: string}>|null */
    private ?array $stored = null;

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly AuditLogger $audit,
        private readonly FileStorageService $files,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function definitions(): array
    {
        return (array) config('erp.settings', []);
    }

    /** @return array<string, mixed>|null */
    public function definition(string $key): ?array
    {
        return $this->definitions()[$key] ?? null;
    }

    public function isDefined(string $key): bool
    {
        return $this->definition($key) !== null;
    }

    /**
     * Typed value of a setting: stored value, else the configured default,
     * else $default (also returned when the resolved value is null).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $definition = $this->definition($key);
        $stored = $this->stored();

        if (array_key_exists($key, $stored)) {
            $value = $this->decode($stored[$key]['value'], $definition['type'] ?? $stored[$key]['type']);
        } elseif ($definition !== null) {
            $value = $this->normalize($key, $definition['default'] ?? null, $definition['type']);
        } else {
            $value = null;
        }

        return $value ?? $default;
    }

    /** Set a single setting (validated by the caller). The change is audited. */
    public function set(string $key, mixed $value): void
    {
        $this->update([$key => $value]);
    }

    /**
     * Persist several settings atomically and audit the changed keys as one
     * "settings.updated" entry. Values must already be validated; they are
     * normalized to the setting's type. Unchanged values are skipped.
     *
     * @param  array<string, mixed>  $values
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public function update(array $values): array
    {
        $unknown = array_diff(array_keys($values), array_keys($this->definitions()));
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown setting(s): '.implode(', ', $unknown).'.');
        }

        $normalized = [];
        foreach ($values as $key => $value) {
            $normalized[$key] = $this->normalize($key, $value, $this->definitions()[$key]['type']);
        }

        [$old, $new, $replacedFiles] = DB::transaction(function () use ($normalized): array {
            $old = [];
            $new = [];
            $replacedFiles = [];
            $now = now();

            foreach ($normalized as $key => $value) {
                $definition = $this->definitions()[$key];
                $current = $this->get($key);

                if ($this->encode($current, $definition['type']) === $this->encode($value, $definition['type'])) {
                    continue;
                }

                Setting::query()->upsert([[
                    'group' => $definition['group'],
                    'key' => $key,
                    'value' => $this->encode($value, $definition['type']),
                    'type' => $definition['type'],
                    'is_public' => (bool) ($definition['is_public'] ?? false),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], ['key'], ['group', 'value', 'type', 'is_public', 'updated_at']);

                $old[$key] = $current;
                $new[$key] = $value;

                if ($definition['type'] === Setting::TYPE_FILE && is_string($current) && $current !== '') {
                    $replacedFiles[] = [$current, $this->diskFor($key)];
                }
            }

            if ($new !== []) {
                $this->audit->log('settings.updated', null, $old, $new, ['keys' => array_keys($new)]);
            }

            return [$old, $new, $replacedFiles];
        }, 3);

        $this->flush();

        // When called inside an outer transaction, flush again (and only then drop
        // replaced files) once that transaction has really committed.
        DB::afterCommit(function () use ($replacedFiles): void {
            $this->flush();

            foreach ($replacedFiles as [$path, $disk]) {
                $this->files->delete($path, $disk);
            }
        });

        return ['old' => $old, 'new' => $new];
    }

    /**
     * Store a new institute logo on the public disk and point logo_path at it.
     * The previous logo file is removed after the setting is committed.
     */
    public function storeLogo(UploadedFile $file): ?string
    {
        $disk = $this->diskFor('logo_path');
        $stored = $this->files->store($file, (string) config('erp.uploads.directories.logo', 'settings'), $disk);

        try {
            $this->update(['logo_path' => $stored['path']]);
        } catch (Throwable $e) {
            $this->files->delete($stored['path'], $disk);

            throw $e;
        }

        return $this->fileUrl('logo_path');
    }

    /** Public URL of a file setting (null when unset or not on the public disk). */
    public function fileUrl(string $key): ?string
    {
        $path = $this->get($key);

        if (! is_string($path) || $path === '' || $this->diskFor($key) !== FileStorageService::PUBLIC_DISK) {
            return null;
        }

        return $this->files->publicUrl($path);
    }

    /** Absolute local path of a file setting, when the file exists (e.g. for PDF embedding). */
    public function localFilePath(string $key): ?string
    {
        $path = $this->get($key);

        return is_string($path) ? $this->files->localPath($path, $this->diskFor($key)) : null;
    }

    /**
     * Values of every setting in a group, keyed by setting key.
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $values = [];
        foreach ($this->definitions() as $key => $definition) {
            if ($definition['group'] === $group) {
                $values[$key] = $this->get($key);
            }
        }

        return $values;
    }

    /**
     * Values of every defined setting, keyed by setting key.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];
        foreach (array_keys($this->definitions()) as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /**
     * Settings flagged is_public, safe for unauthenticated clients. File
     * settings are exposed as URLs ("logo_path" => "logo_url").
     *
     * @return array<string, mixed>
     */
    public function public(): array
    {
        $values = [];
        foreach ($this->definitions() as $key => $definition) {
            if (! ($definition['is_public'] ?? false)) {
                continue;
            }

            if ($definition['type'] === Setting::TYPE_FILE) {
                $values[$this->urlKey($key)] = $this->fileUrl($key);
            } else {
                $values[$key] = $this->get($key);
            }
        }

        return $values;
    }

    /**
     * Every setting with its metadata, grouped for the settings screen.
     * File settings expose their public URL as the value (never the path).
     *
     * @return array<string, array{label: string, settings: list<array<string, mixed>>}>
     */
    public function grouped(): array
    {
        $groups = [];
        foreach ((array) config('erp.setting_groups', []) as $group => $label) {
            $groups[$group] = ['label' => $label, 'settings' => []];
        }

        foreach ($this->definitions() as $key => $definition) {
            $group = $definition['group'];
            $groups[$group] ??= ['label' => Str::headline($group), 'settings' => []];

            $item = [
                'key' => $key,
                'label' => $definition['label'] ?? Str::headline($key),
                'type' => $definition['type'],
                'value' => $definition['type'] === Setting::TYPE_FILE ? $this->fileUrl($key) : $this->get($key),
                'is_public' => (bool) ($definition['is_public'] ?? false),
            ];

            if (isset($definition['options'])) {
                $item['options'] = $definition['options'];
            }

            $groups[$group]['settings'][] = $item;
        }

        return array_filter($groups, fn (array $group) => $group['settings'] !== []);
    }

    /** Drop the cached settings (after writes or direct table changes). */
    public function flush(): void
    {
        $this->stored = null;
        $this->cache->forget(self::CACHE_KEY);
    }

    /** Stored value encoded for the settings table. */
    public function encode(mixed $value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            return match ($type) {
                Setting::TYPE_BOOLEAN => $value ? '1' : '0',
                Setting::TYPE_JSON => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                default => (string) $value,
            };
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Setting value cannot be encoded as JSON.', 0, $e);
        }
    }

    /** @return array<string, array{value: string|null, type: string}> */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        $cached = $this->cache->get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $this->stored = $cached;
        }

        // Before migrations have run (fresh install) every setting resolves to its default.
        if (! Schema::hasTable('settings')) {
            return [];
        }

        $rows = Setting::query()
            ->get(['key', 'value', 'type'])
            ->mapWithKeys(fn (Setting $setting) => [$setting->key => ['value' => $setting->value, 'type' => $setting->type]])
            ->all();

        $this->cache->forever(self::CACHE_KEY, $rows);

        return $this->stored = $rows;
    }

    private function decode(?string $raw, string $type): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($type) {
            Setting::TYPE_INTEGER => is_numeric($raw) ? (int) $raw : null,
            Setting::TYPE_DECIMAL => is_numeric($raw) ? Money::of($raw) : null,
            Setting::TYPE_BOOLEAN => in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true),
            Setting::TYPE_JSON => is_array($decoded = json_decode($raw, true)) ? $decoded : null,
            default => $raw,
        };
    }

    /** Convert an input or default value to the setting's PHP type. */
    private function normalize(string $key, mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        switch ($type) {
            case Setting::TYPE_INTEGER:
                $int = filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
                if ($int === null || is_bool($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be an integer.");
                }

                return $int;

            case Setting::TYPE_DECIMAL:
                if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be a decimal number.");
                }

                return Money::of($value);

            case Setting::TYPE_BOOLEAN:
                $bool = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($bool === null) {
                    throw new InvalidArgumentException("Setting [{$key}] must be true or false.");
                }

                return $bool;

            case Setting::TYPE_JSON:
                if (is_string($value)) {
                    $value = json_decode($value, true);
                }
                if (! is_array($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be an array.");
                }

                return array_is_list($value) ? array_values($value) : $value;

            default:
                if (! is_scalar($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be a string.");
                }

                return (string) $value;
        }
    }

    private function diskFor(string $key): string
    {
        return (string) ($this->definition($key)['disk'] ?? FileStorageService::PUBLIC_DISK);
    }

    private function urlKey(string $key): string
    {
        return Str::endsWith($key, '_path') ? Str::replaceLast('_path', '_url', $key) : $key.'_url';
    }
}
