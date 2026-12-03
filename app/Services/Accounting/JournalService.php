<?php

namespace App\Services\Accounting;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\DocumentNumberService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Journal voucher lifecycle (docs/ARCHITECTURE.md §7.6):
 * draft (editable, deletable) → posted (immutable) → reversed (by a new posted
 * entry with swapped lines that references the original via reversal_of_id).
 *
 * Validation applied to every draft save, every posting and every reversal:
 *  - at least two lines; each line has exactly one side > 0 (no negatives);
 *  - Σdebit = Σcredit > 0;
 *  - every account exists, is active and is not a group account;
 *  - the entry date falls in an open accounting period (auto-created when missing);
 *  - voucher-type rules (not for reversals, which mirror an already valid entry):
 *    payment credits a cash-like account, receipt debits one, contra uses only
 *    cash-like accounts (cash, bank, mobile wallet).
 * Violations raise BusinessRuleException 422 with errors keyed by field
 * ("lines", "lines.2.account_id", ...); state conflicts raise 409.
 *
 * System entries (is_system, created by PostingService) can never be edited,
 * deleted or manually reversed — they are reversed through their source.
 * Every write runs in a transaction (a savepoint when nested) and locks the
 * entry row before changing its state.
 */
class JournalService
{
    private const int SEARCH_MAX_LENGTH = 100;

    public function __construct(
        private readonly AccountingPeriodService $periods,
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, JournalEntry> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        $search = mb_substr(trim((string) $search), 0, self::SEARCH_MAX_LENGTH);

        return QueryBuilder::for(
            JournalEntry::query()->with(['period:id,name,fiscal_year,status', 'creator:id,name', 'postedBy:id,name']),
        )
            ->allowedFilters(
                AllowedFilter::exact('voucher_type'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('accounting_period_id'),
                AllowedFilter::callback('is_system', fn (Builder $query, mixed $value) => $query->where('is_system', self::truthy($value))),
                AllowedFilter::callback('date_from', fn (Builder $query, mixed $value) => $query->where('entry_date', '>=', (string) $value)),
                AllowedFilter::callback('date_to', fn (Builder $query, mixed $value) => $query->where('entry_date', '<=', (string) $value)),
                AllowedFilter::callback('account_id', fn (Builder $query, mixed $value) => $query->whereHas(
                    'lines',
                    fn (Builder $lines) => $lines->whereIn('account_id', array_map('intval', (array) $value)),
                )),
                AllowedFilter::callback('student_id', fn (Builder $query, mixed $value) => $query->whereHas(
                    'lines',
                    fn (Builder $lines) => $lines->whereIn('student_id', array_map('intval', (array) $value)),
                )),
            )
            ->allowedSorts('entry_date', 'voucher_no', 'created_at', 'total_debit', 'id')
            ->defaultSort('-entry_date', '-id')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(fn (Builder $q) => $q
                    ->where('voucher_no', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('narration', 'like', $like));
            })
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Creates a validated draft voucher; the voucher number is assigned immediately.
     *
     * @param  array{voucher_type: VoucherType|string, entry_date: CarbonInterface|string, reference?: string|null, narration?: string|null, lines: array<int, array<string, mixed>>}  $data
     */
    public function createDraft(array $data, ?User $actor = null): JournalEntry
    {
        return DB::transaction(function () use ($data, $actor): JournalEntry {
            $entry = $this->storeDraft($data, $actor);

            return $this->loadForDisplay($entry);
        }, 3);
    }

    /**
     * Replaces the header and lines of a draft. The voucher is re-numbered when
     * its type or the year of its date changes (numbers are per type and year).
     *
     * @param  array{voucher_type: VoucherType|string, entry_date: CarbonInterface|string, reference?: string|null, narration?: string|null, lines: array<int, array<string, mixed>>}  $data
     */
    public function updateDraft(JournalEntry $entry, array $data, ?User $actor = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor): JournalEntry {
            $locked = $this->lock($entry);
            $this->ensureEditableDraft($locked, 'edited');

            $type = $this->voucherType($data['voucher_type']);
            $date = $this->day($data['entry_date']);
            $lines = $this->normalizeLines($data['lines'] ?? []);
            $this->validateLines($type, $lines);
            $period = $this->periods->resolveOpenPeriod($date);
            [$debit, $credit] = $this->totals($lines);

            $renumber = $locked->voucher_type !== $type || $locked->entry_date->year !== $date->year;

            $locked->fill([
                'voucher_no' => $renumber ? $this->numbers->next($type->sequenceType(), $date) : $locked->voucher_no,
                'voucher_type' => $type,
                'entry_date' => $date->toDateString(),
                'accounting_period_id' => $period->getKey(),
                'reference' => $this->text($data['reference'] ?? null, 100),
                'narration' => $this->text($data['narration'] ?? null),
                'total_debit' => $debit,
                'total_credit' => $credit,
                'updated_by' => $this->actorId($actor),
            ])->save();

            $locked->lines()->delete();
            $this->writeLines($locked, $lines);

            return $this->loadForDisplay($locked);
        }, 3);
    }

    /** Deletes a draft voucher and its lines (409 for posted, reversed or system entries). */
    public function deleteDraft(JournalEntry $entry): void
    {
        DB::transaction(function () use ($entry): void {
            $locked = $this->lock($entry);
            $this->ensureEditableDraft($locked, 'deleted');

            $locked->lines()->delete();
            $locked->delete();
        }, 3);
    }

    /** Posts a draft after re-validating it against the current accounts and periods. */
    public function post(JournalEntry $entry, ?User $actor = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $actor): JournalEntry {
            $locked = $this->lock($entry);

            if (! $locked->isDraft()) {
                throw new BusinessRuleException(
                    "Journal entry {$locked->voucher_no} is already {$locked->status->value}.",
                    409,
                    [],
                    'journal_not_draft',
                );
            }

            $lines = $this->linesOf($locked);
            $this->validateLines($locked->voucher_type, $lines);
            $period = $this->periods->resolveOpenPeriod($locked->entry_date);

            $this->markPosted($locked, $lines, $period->getKey(), $actor);

            return $this->loadForDisplay($locked);
        }, 3);
    }

    /**
     * Validates and posts a new manual voucher in one step.
     *
     * @param  array{voucher_type: VoucherType|string, entry_date: CarbonInterface|string, reference?: string|null, narration?: string|null, lines: array<int, array<string, mixed>>}  $data
     */
    public function createAndPost(array $data, ?User $actor = null): JournalEntry
    {
        return DB::transaction(function () use ($data, $actor): JournalEntry {
            $entry = $this->storeDraft($data, $actor);
            $this->markPosted($entry, $this->linesOf($entry), $entry->accounting_period_id, $actor);

            return $this->loadForDisplay($entry);
        }, 3);
    }

    /**
     * Reverses a posted manual voucher with a new posted entry (swapped lines)
     * dated $date (default today). System entries must be reversed through
     * their source document (409).
     */
    public function reverse(JournalEntry $entry, string $reason, CarbonInterface|string|null $date = null, ?User $actor = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $reason, $date, $actor): JournalEntry {
            $locked = $this->lock($entry);

            if ($locked->is_system) {
                throw new BusinessRuleException(
                    "Journal entry {$locked->voucher_no} was generated automatically from {$this->sourceLabel($locked)}. Reverse it through its source document instead (void the payment, cancel the invoice or the expense).",
                    409,
                    [],
                    'journal_system_entry',
                );
            }

            $reversal = $this->performReversal($locked, $reason, $this->day($date ?? today()), null, $actor);

            return $this->loadForDisplay($reversal);
        }, 3);
    }

    // ---------------------------------------------------------------------------------
    // System entries (PostingService)
    // ---------------------------------------------------------------------------------

    /** The entry recorded for (source, event), if any. */
    public function findBySource(Model $source, string $event): ?JournalEntry
    {
        return $this->findBySourceKey($source->getMorphClass(), (int) $source->getKey(), $event);
    }

    /**
     * Records a posted system entry for (source, event). Idempotent: when an
     * entry already exists for that pair it is returned unchanged (the unique
     * index on source_type/source_id/source_event is the last line of defence
     * against concurrent duplicates).
     *
     * @param  array{voucher_type: VoucherType, entry_date: CarbonInterface|string, reference?: string|null, narration?: string|null, lines: array<int, array<string, mixed>>}  $data
     */
    public function recordSystemEntry(Model $source, string $event, array $data): JournalEntry
    {
        return DB::transaction(function () use ($source, $event, $data): JournalEntry {
            $existing = $this->findBySource($source, $event);
            if ($existing !== null) {
                return $existing;
            }

            $type = $this->voucherType($data['voucher_type']);
            $date = $this->day($data['entry_date']);
            $lines = $this->normalizeLines($data['lines']);
            $this->validateLines($type, $lines);
            $period = $this->periods->resolveOpenPeriod($date);
            [$debit, $credit] = $this->totals($lines);
            $actorId = $this->actorId(null);

            try {
                // Savepoint: on a duplicate (concurrent posting for the same source/event)
                // the voucher number reserved here is rolled back as well.
                $entry = DB::transaction(fn (): JournalEntry => JournalEntry::query()->create([
                    'voucher_no' => $this->numbers->next($type->sequenceType(), $date),
                    'voucher_type' => $type,
                    'entry_date' => $date->toDateString(),
                    'accounting_period_id' => $period->getKey(),
                    'reference' => $this->text($data['reference'] ?? null, 100),
                    'narration' => $this->text($data['narration'] ?? null),
                    'status' => JournalStatus::Draft,
                    'is_system' => true,
                    'source_type' => $source->getMorphClass(),
                    'source_id' => $source->getKey(),
                    'source_event' => $event,
                    'total_debit' => $debit,
                    'total_credit' => $credit,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]));
            } catch (UniqueConstraintViolationException $e) {
                $concurrent = JournalEntry::query()
                    ->where('source_type', $source->getMorphClass())
                    ->where('source_id', $source->getKey())
                    ->where('source_event', $event)
                    ->lockForUpdate()
                    ->first();

                if ($concurrent === null) {
                    throw $e;
                }

                return $concurrent;
            }

            $this->writeLines($entry, $lines);
            $this->markPosted($entry, $lines, $period->getKey(), null);

            return $entry;
        }, 3);
    }

    /**
     * Reverses a posted system entry, dated today (or the original entry date
     * when that lies in the future), recording the reversal under
     * (original source, $event). Idempotent per (source, $event).
     */
    public function reverseSystemEntry(JournalEntry $original, string $event, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($original, $event, $reason): JournalEntry {
            if ($original->source_type !== null && $original->source_id !== null) {
                $existing = $this->findBySourceKey($original->source_type, $original->source_id, $event);
                if ($existing !== null) {
                    return $existing;
                }
            }

            $locked = $this->lock($original);
            if ($locked->isReversed() && $locked->reversed_by_entry_id !== null) {
                return JournalEntry::query()->findOrFail($locked->reversed_by_entry_id);
            }

            $today = $this->day(today());
            $date = $locked->entry_date->toDateString() > $today->toDateString() ? $this->day($locked->entry_date) : $today;

            return $this->performReversal($locked, $reason, $date, $event, null);
        }, 3);
    }

    // ---------------------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------------------

    /** @param  array<string, mixed>  $data */
    private function storeDraft(array $data, ?User $actor): JournalEntry
    {
        $type = $this->voucherType($data['voucher_type']);
        $date = $this->day($data['entry_date']);
        $lines = $this->normalizeLines($data['lines'] ?? []);
        $this->validateLines($type, $lines);
        $period = $this->periods->resolveOpenPeriod($date);
        [$debit, $credit] = $this->totals($lines);
        $actorId = $this->actorId($actor);

        $entry = JournalEntry::query()->create([
            'voucher_no' => $this->numbers->next($type->sequenceType(), $date),
            'voucher_type' => $type,
            'entry_date' => $date->toDateString(),
            'accounting_period_id' => $period->getKey(),
            'reference' => $this->text($data['reference'] ?? null, 100),
            'narration' => $this->text($data['narration'] ?? null),
            'status' => JournalStatus::Draft,
            'is_system' => false,
            'total_debit' => $debit,
            'total_credit' => $credit,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        $this->writeLines($entry, $lines);

        return $entry;
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}>  $lines
     */
    private function markPosted(JournalEntry $entry, array $lines, int $periodId, ?User $actor): void
    {
        [$debit, $credit] = $this->totals($lines);
        $actorId = $this->actorId($actor);

        $entry->forceFill([
            'status' => JournalStatus::Posted,
            'accounting_period_id' => $periodId,
            'total_debit' => $debit,
            'total_credit' => $credit,
            'posted_at' => now(),
            'posted_by' => $actorId,
            'updated_by' => $actorId,
        ])->save();

        $this->audit->log('journal.posted', $entry, ['status' => JournalStatus::Draft->value], ['status' => JournalStatus::Posted->value], array_filter([
            'voucher_no' => $entry->voucher_no,
            'voucher_type' => $entry->voucher_type->value,
            'entry_date' => $entry->entry_date->toDateString(),
            'amount' => $debit,
            'is_system' => $entry->is_system,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'source_event' => $entry->source_event,
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * Creates the posted reversal of a locked original entry and marks the original reversed.
     */
    private function performReversal(JournalEntry $original, string $reason, CarbonImmutable $date, ?string $sourceEvent, ?User $actor): JournalEntry
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('A reason is required to reverse a journal entry.', 422, ['reason' => ['A reason is required.']]);
        }

        if ($original->isDraft()) {
            throw new BusinessRuleException(
                "Journal entry {$original->voucher_no} is a draft. Delete it instead of reversing it.",
                409,
                [],
                'journal_not_posted',
            );
        }

        if ($original->isReversed()) {
            throw new BusinessRuleException("Journal entry {$original->voucher_no} has already been reversed.", 409, [], 'journal_already_reversed');
        }

        if ($original->reversal_of_id !== null) {
            throw new BusinessRuleException(
                "Journal entry {$original->voucher_no} is itself a reversal and cannot be reversed. Record a new voucher instead.",
                409,
                [],
                'journal_is_reversal',
            );
        }

        if ($date->toDateString() < $original->entry_date->toDateString()) {
            throw new BusinessRuleException(
                "The reversal date cannot be earlier than the entry date ({$original->entry_date->toDateString()}).",
                422,
                ['date' => ['The reversal date cannot be earlier than the original entry date.']],
            );
        }

        $lines = array_map(fn (array $line): array => [...$line, 'debit' => $line['credit'], 'credit' => $line['debit']], $this->linesOf($original));
        $this->validateLines($original->voucher_type, $lines, false);
        $period = $this->periods->resolveOpenPeriod($date);
        [$debit, $credit] = $this->totals($lines);
        $actorId = $this->actorId($actor);

        $reversal = JournalEntry::query()->create([
            'voucher_no' => $this->numbers->next($original->voucher_type->sequenceType(), $date),
            'voucher_type' => $original->voucher_type,
            'entry_date' => $date->toDateString(),
            'accounting_period_id' => $period->getKey(),
            'reference' => $original->voucher_no,
            'narration' => Str::limit("Reversal of {$original->voucher_no}: {$reason}", 2000, ''),
            'status' => JournalStatus::Draft,
            'is_system' => $original->is_system,
            'source_type' => $sourceEvent !== null ? $original->source_type : null,
            'source_id' => $sourceEvent !== null ? $original->source_id : null,
            'source_event' => $sourceEvent,
            'total_debit' => $debit,
            'total_credit' => $credit,
            'reversal_of_id' => $original->getKey(),
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        $this->writeLines($reversal, $lines);

        $reversal->forceFill([
            'status' => JournalStatus::Posted,
            'posted_at' => now(),
            'posted_by' => $actorId,
        ])->save();

        $original->forceFill([
            'status' => JournalStatus::Reversed,
            'reversed_by_entry_id' => $reversal->getKey(),
            'reversed_at' => now(),
            'reversal_reason' => Str::limit($reason, 500, ''),
            'updated_by' => $actorId,
        ])->save();

        $this->audit->log('journal.reversed', $original, ['status' => JournalStatus::Posted->value], ['status' => JournalStatus::Reversed->value], array_filter([
            'voucher_no' => $original->voucher_no,
            'reversal_entry_id' => $reversal->getKey(),
            'reversal_voucher_no' => $reversal->voucher_no,
            'reversal_date' => $date->toDateString(),
            'reason' => $reason,
            'amount' => $debit,
            'source_event' => $sourceEvent,
        ], fn (mixed $value): bool => $value !== null));

        return $reversal;
    }

    /**
     * Validates voucher lines (see class doc). Returns the involved accounts keyed by id.
     *
     * @param  list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}>  $lines
     * @return Collection<int, Account>
     */
    private function validateLines(VoucherType $type, array $lines, bool $voucherRules = true): Collection
    {
        $errors = [];

        if (count($lines) < 2) {
            $errors['lines'][] = 'A journal entry needs at least two lines.';
        }

        /** @var Collection<int, Account> $accounts */
        $accounts = Account::query()
            ->whereKey(array_values(array_unique(array_column($lines, 'account_id'))))
            ->get()
            ->keyBy('id');

        $debit = Money::zero();
        $credit = Money::zero();
        $lineErrors = false;

        foreach ($lines as $index => $line) {
            $number = $index + 1;

            if (Money::isNegative($line['debit']) || Money::isNegative($line['credit'])) {
                $errors["lines.{$index}.debit"][] = "Line {$number}: amounts cannot be negative.";
                $lineErrors = true;
            } elseif (Money::isPositive($line['debit']) && Money::isPositive($line['credit'])) {
                $errors["lines.{$index}.debit"][] = "Line {$number} must have either a debit or a credit amount, not both.";
                $lineErrors = true;
            } elseif (! Money::isPositive($line['debit']) && ! Money::isPositive($line['credit'])) {
                $errors["lines.{$index}.debit"][] = "Line {$number} must have a debit or a credit amount greater than zero.";
                $lineErrors = true;
            }

            $account = $accounts->get($line['account_id']);
            if ($account === null) {
                $errors["lines.{$index}.account_id"][] = "Line {$number}: the selected account does not exist.";
                $lineErrors = true;
            } elseif ($account->is_group) {
                $errors["lines.{$index}.account_id"][] = "Line {$number}: {$account->code} · {$account->name} is a group account and cannot be posted to.";
                $lineErrors = true;
            } elseif (! $account->is_active) {
                $errors["lines.{$index}.account_id"][] = "Line {$number}: {$account->code} · {$account->name} is inactive.";
                $lineErrors = true;
            }

            $debit = Money::add($debit, $line['debit']);
            $credit = Money::add($credit, $line['credit']);
        }

        if (! $lineErrors && count($lines) >= 2) {
            if (! Money::eq($debit, $credit)) {
                $errors['lines'][] = 'Total debits ('.Money::format($debit, '').') must equal total credits ('.Money::format($credit, '').').';
            } elseif (! Money::isPositive($debit)) {
                $errors['lines'][] = 'The voucher total must be greater than zero.';
            }
        }

        if ($voucherRules && $errors === []) {
            $errors = $this->voucherTypeErrors($type, $lines, $accounts);
        }

        if ($errors !== []) {
            $first = (array) reset($errors);

            throw new BusinessRuleException((string) reset($first), 422, $errors, 'journal_invalid');
        }

        return $accounts;
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}>  $lines
     * @param  Collection<int, Account>  $accounts
     * @return array<string, list<string>>
     */
    private function voucherTypeErrors(VoucherType $type, array $lines, Collection $accounts): array
    {
        $isCash = fn (array $line): bool => (bool) $accounts->get($line['account_id'])?->isCashLike();

        return match ($type) {
            VoucherType::Payment => collect($lines)->contains(fn (array $line): bool => $isCash($line) && Money::isPositive($line['credit']))
                ? []
                : ['lines' => ['A payment voucher must credit a cash, bank or mobile wallet account.']],
            VoucherType::Receipt => collect($lines)->contains(fn (array $line): bool => $isCash($line) && Money::isPositive($line['debit']))
                ? []
                : ['lines' => ['A receipt voucher must debit a cash, bank or mobile wallet account.']],
            VoucherType::Contra => collect($lines)
                ->reject($isCash)
                ->keys()
                ->mapWithKeys(fn (int $index): array => [
                    "lines.{$index}.account_id" => ['Line '.($index + 1).': contra vouchers may only use cash, bank or mobile wallet accounts.'],
                ])
                ->all(),
            VoucherType::Journal, VoucherType::Adjustment => [],
        };
    }

    /**
     * @param  array<int, mixed>  $lines
     * @return list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}>
     */
    private function normalizeLines(array $lines): array
    {
        $normalized = [];

        foreach (array_values($lines) as $line) {
            $line = (array) $line;
            $student = $line['student_id'] ?? null;

            $normalized[] = [
                'account_id' => (int) ($line['account_id'] ?? 0),
                'debit' => Money::of($line['debit'] ?? null),
                'credit' => Money::of($line['credit'] ?? null),
                'description' => $this->text($line['description'] ?? null, 500),
                'student_id' => $student === null || $student === '' ? null : (int) $student,
            ];
        }

        return $normalized;
    }

    /** @return list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}> */
    private function linesOf(JournalEntry $entry): array
    {
        return $entry->lines()
            ->orderBy('line_no')
            ->get()
            ->map(fn (JournalLine $line): array => [
                'account_id' => $line->account_id,
                'debit' => Money::of($line->debit),
                'credit' => Money::of($line->credit),
                'description' => $line->description,
                'student_id' => $line->student_id,
            ])
            ->all();
    }

    /** @param  list<array{account_id: int, debit: string, credit: string, description: string|null, student_id: int|null}>  $lines */
    private function writeLines(JournalEntry $entry, array $lines): void
    {
        foreach ($lines as $index => $line) {
            JournalLine::query()->create([
                'journal_entry_id' => $entry->getKey(),
                'line_no' => $index + 1,
                'account_id' => $line['account_id'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'description' => $line['description'],
                'student_id' => $line['student_id'],
            ]);
        }
    }

    /**
     * @param  list<array{debit: string, credit: string}>  $lines
     * @return array{0: string, 1: string}
     */
    private function totals(array $lines): array
    {
        return [Money::sum(array_column($lines, 'debit')), Money::sum(array_column($lines, 'credit'))];
    }

    private function ensureEditableDraft(JournalEntry $entry, string $action): void
    {
        if ($entry->is_system) {
            throw new BusinessRuleException(
                "Journal entry {$entry->voucher_no} was generated automatically and cannot be {$action}.",
                409,
                [],
                'journal_system_entry',
            );
        }

        if (! $entry->isDraft()) {
            throw new BusinessRuleException(
                "Journal entry {$entry->voucher_no} is {$entry->status->value} and can no longer be {$action}.",
                409,
                [],
                'journal_not_draft',
            );
        }
    }

    private function lock(JournalEntry $entry): JournalEntry
    {
        return JournalEntry::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
    }

    private function findBySourceKey(string $sourceType, int $sourceId, string $event): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('source_event', $event)
            ->first();
    }

    /** Loads everything the voucher screen and PDF need. */
    public function loadForDisplay(JournalEntry $entry): JournalEntry
    {
        return $entry->load([
            'lines' => fn ($query) => $query->orderBy('line_no'),
            'lines.account:id,code,name,type,sub_type,is_group,is_active',
            'lines.student' => fn ($query) => $query->withTrashed()->select(['id', 'student_code', 'name']),
            'period:id,name,fiscal_year,status,start_date,end_date',
            'creator:id,name',
            'updater:id,name',
            'postedBy:id,name',
            'reversalOf:id,voucher_no,entry_date',
            'reversedBy:id,voucher_no,entry_date',
        ]);
    }

    private function sourceLabel(JournalEntry $entry): string
    {
        if ($entry->source_type === null) {
            return 'another document';
        }

        return Str::lower(Str::headline(class_basename($entry->source_type))).' #'.$entry->source_id;
    }

    private function voucherType(VoucherType|string $type): VoucherType
    {
        return $type instanceof VoucherType ? $type : VoucherType::from($type);
    }

    private function day(CarbonInterface|string $date): CarbonImmutable
    {
        return ($date instanceof CarbonInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date))->startOfDay();
    }

    private function text(mixed $value, ?int $max = null): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return $max !== null ? mb_substr($text, 0, $max) : $text;
    }

    private function actorId(?User $actor): ?int
    {
        $id = $actor?->getKey() ?? Auth::id();

        return $id === null ? null : (int) $id;
    }

    private static function truthy(mixed $value): bool
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
