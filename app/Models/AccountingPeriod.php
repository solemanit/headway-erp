<?php

namespace App\Models;

use App\Enums\PeriodStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\AccountingPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A monthly accounting period (e.g. "Dec 2026" in fiscal year "2026-2027").
 *
 * @property int $id
 * @property string $name
 * @property string $fiscal_year
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property PeriodStatus $status
 * @property int|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AccountingPeriod extends Model
{
    /** @use HasFactory<AccountingPeriodFactory> */
    use Auditable, HasFactory, NormalizesDateColumns;

    protected $fillable = ['name', 'fiscal_year', 'start_date', 'end_date', 'status', 'closed_by', 'closed_at'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => PeriodStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<JournalEntry, $this> */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->status === PeriodStatus::Open;
    }

    public function contains(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $this->start_date->toDateString() <= $day && $this->end_date->toDateString() >= $day;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PeriodStatus::Open->value);
    }

    /**
     * The period(s) whose date range includes the given date.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function covering(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();

        $query->where($query->qualifyColumn('start_date'), '<=', $day)
            ->where($query->qualifyColumn('end_date'), '>=', $day);
    }
}
