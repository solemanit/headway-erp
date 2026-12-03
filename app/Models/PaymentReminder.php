<?php

namespace App\Models;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentReminderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log of one installment reminder attempt. This table is itself an append-only
 * log, so it is intentionally not audited (that would only duplicate it).
 *
 * @property int $id
 * @property int $installment_id
 * @property int $student_id
 * @property ReminderType $type
 * @property ReminderChannel $channel
 * @property string|null $recipient
 * @property ReminderStatus $status
 * @property string|null $error
 * @property int|null $sent_by
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PaymentReminder extends Model
{
    /** @use HasFactory<PaymentReminderFactory> */
    use HasFactory;

    protected $fillable = ['installment_id', 'student_id', 'type', 'channel', 'recipient', 'status', 'error', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return [
            'type' => ReminderType::class,
            'channel' => ReminderChannel::class,
            'status' => ReminderStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Installment, $this> */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(Installment::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * The staff member who sent a manual reminder (null for scheduled ones).
     *
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
