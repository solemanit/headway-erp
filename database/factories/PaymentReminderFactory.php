<?php

namespace Database\Factories;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\Installment;
use App\Models\PaymentReminder;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Scheduled upcoming-installment email reminder that was sent successfully.
 *
 * @extends Factory<PaymentReminder>
 */
class PaymentReminderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'installment_id' => Installment::factory(),
            'student_id' => fn (array $attributes) => Installment::query()->whereKey($attributes['installment_id'])->value('student_id'),
            'type' => ReminderType::Upcoming,
            'channel' => ReminderChannel::Mail,
            'recipient' => fn (array $attributes) => Student::withTrashed()->whereKey($attributes['student_id'])->value('email'),
            'status' => ReminderStatus::Sent,
            'error' => null,
            'sent_by' => null,
            'sent_at' => now()->subDays(fake()->numberBetween(0, 20)),
        ];
    }

    public function overdue(): static
    {
        return $this->state(['type' => ReminderType::Overdue]);
    }

    /** Sent by a staff member from the installments screen. */
    public function manual(): static
    {
        return $this->state(['type' => ReminderType::Manual, 'sent_by' => User::factory()]);
    }

    public function inApp(): static
    {
        return $this->state(['channel' => ReminderChannel::Database, 'recipient' => null]);
    }

    public function failed(string $error = 'Connection could not be established with host smtp.example.com.'): static
    {
        return $this->state(['status' => ReminderStatus::Failed, 'error' => $error]);
    }

    public function skipped(): static
    {
        return $this->state(['status' => ReminderStatus::Skipped, 'error' => 'Student has no email address.', 'recipient' => null]);
    }
}
