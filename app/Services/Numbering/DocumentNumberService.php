<?php

namespace App\Services\Numbering;

use App\Models\NumberSequence;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Generates sequential document numbers (docs/ARCHITECTURE.md §3.10), e.g.
 * INV-2026-000001, TXN-20261201-000001, EMP-0001.
 *
 * Formats, padding and reset periods are defined in config('erp.numbering');
 * prefixes come from settings. Each sequence row (e.g. "invoice:2026") is
 * locked with SELECT ... FOR UPDATE, so call next() inside the caller's
 * transaction: the number is then reserved until that transaction commits
 * and is released (re-used) if it rolls back. When called outside a
 * transaction, next() opens its own.
 */
class DocumentNumberService
{
    private const int MAX_CREATE_ATTEMPTS = 3;

    public function __construct(private readonly SettingsService $settings) {}

    public function next(string $type, ?CarbonInterface $date = null): string
    {
        $definition = $this->definition($type);
        $date = $date !== null ? CarbonImmutable::instance($date) : CarbonImmutable::now();
        $key = $this->sequenceKey($type, $date);

        $number = DB::transactionLevel() > 0
            ? $this->increment($key)
            : DB::transaction(fn (): int => $this->increment($key), 3);

        return $this->format($definition, $date, $number);
    }

    /** Sequence row key, e.g. "invoice:2026", "transaction:20261201", "employee". */
    public function sequenceKey(string $type, ?CarbonInterface $date = null): string
    {
        $definition = $this->definition($type);
        $date ??= CarbonImmutable::now();

        return match ($definition['reset']) {
            'yearly' => $type.':'.$date->format('Y'),
            'daily' => $type.':'.$date->format('Ymd'),
            'never' => $type,
            default => throw new InvalidArgumentException("Invalid reset period [{$definition['reset']}] for document number type [{$type}]."),
        };
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys((array) config('erp.numbering', []));
    }

    /**
     * Lock (creating when missing) the sequence row and bump it by one.
     * Must run inside a transaction.
     */
    private function increment(string $key): int
    {
        $sequence = $this->lockSequence($key);
        $sequence->increment('last_number');

        return $sequence->last_number;
    }

    private function lockSequence(string $key): NumberSequence
    {
        for ($attempt = 1; ; $attempt++) {
            $sequence = NumberSequence::query()->where('key', $key)->lockForUpdate()->first();
            if ($sequence !== null) {
                return $sequence;
            }

            try {
                // Savepoint, so a duplicate-key failure does not poison the caller's transaction.
                return DB::transaction(fn (): NumberSequence => NumberSequence::query()->create([
                    'key' => $key,
                    'last_number' => 0,
                ]));
            } catch (UniqueConstraintViolationException $e) {
                // A concurrent transaction created the row first: lock theirs on the next pass.
                if ($attempt >= self::MAX_CREATE_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /** @param  array<string, mixed>  $definition */
    private function format(array $definition, CarbonInterface $date, int $number): string
    {
        return strtr($definition['format'], [
            '{prefix}' => $this->prefix($definition),
            '{Y}' => $date->format('Y'),
            '{Ymd}' => $date->format('Ymd'),
            '{seq}' => str_pad((string) $number, (int) $definition['padding'], '0', STR_PAD_LEFT),
        ]);
    }

    /** @param  array<string, mixed>  $definition */
    private function prefix(array $definition): string
    {
        if (isset($definition['prefix_setting'])) {
            $prefix = trim((string) $this->settings->get($definition['prefix_setting']));
            if ($prefix === '') {
                throw new InvalidArgumentException("The [{$definition['prefix_setting']}] setting is empty.");
            }

            return $prefix;
        }

        return (string) $definition['prefix'];
    }

    /** @return array{format: string, padding: int, reset: string, prefix?: string, prefix_setting?: string} */
    private function definition(string $type): array
    {
        $definition = config("erp.numbering.{$type}");

        if (! is_array($definition) || ! isset($definition['format'], $definition['padding'], $definition['reset'])) {
            throw new InvalidArgumentException("Unknown document number type [{$type}].");
        }

        return $definition;
    }
}
