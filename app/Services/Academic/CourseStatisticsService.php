<?php

namespace App\Services\Academic;

use App\Enums\BatchStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * Per-course statistics for the course detail page (courses.view).
 *
 * Definitions follow docs/ARCHITECTURE.md §7.9:
 *  - enrollments.total: every enrollment except rejected ones; by_status lists every status;
 *  - revenue.total: Σ invoices.total_amount of non-cancelled invoices;
 *  - revenue.collected: Σ completed payments on the course's invoices;
 *  - revenue.outstanding: Σ balance_due of unpaid and partially paid invoices;
 *  - monthly_enrollments: non-rejected enrollments per enrollment month for the
 *    last 12 months (current month included), empty months reported as 0.
 */
class CourseStatisticsService
{
    public const int MONTHS = 12;

    /** @return array<string, mixed> */
    public function forCourse(Course $course, ?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::instance($today ?? now());

        $enrollmentsByStatus = $this->countsByStatus(
            Enrollment::query()->where('course_id', $course->getKey())->toBase(),
            EnrollmentStatus::cases(),
        );
        $batchesByStatus = $this->countsByStatus(
            Batch::query()->where('course_id', $course->getKey())->toBase(),
            BatchStatus::cases(),
        );

        $nonRejected = array_sum(array_map(
            fn (array $row): int => $row['status'] === EnrollmentStatus::Rejected->value ? 0 : $row['count'],
            $enrollmentsByStatus,
        ));

        return [
            'course' => [
                'id' => $course->getKey(),
                'code' => $course->code,
                'name' => $course->name,
            ],
            'enrollments' => [
                'total' => $nonRejected,
                'active' => $this->countFor($enrollmentsByStatus, EnrollmentStatus::Active->value),
                'by_status' => $enrollmentsByStatus,
            ],
            'revenue' => $this->revenue($course),
            'batches' => [
                'total' => array_sum(array_column($batchesByStatus, 'count')),
                'by_status' => $batchesByStatus,
            ],
            'documents_count' => CourseDocument::query()->where('course_id', $course->getKey())->count(),
            'modules_count' => $course->modules()->count(),
            'monthly_enrollments' => $this->monthlyEnrollments($course, $today),
        ];
    }

    /** @return array{total: string, collected: string, outstanding: string} */
    private function revenue(Course $course): array
    {
        $invoices = fn () => Invoice::query()->where('course_id', $course->getKey());

        $total = $invoices()
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->sum('total_amount');

        $outstanding = $invoices()
            ->whereIn('status', array_map(fn (InvoiceStatus $status) => $status->value, InvoiceStatus::outstandingStatuses()))
            ->sum('balance_due');

        $collected = Payment::query()
            ->where('status', PaymentStatus::Completed->value)
            ->whereIn('invoice_id', $invoices()->select('id'))
            ->sum('amount');

        return [
            'total' => Money::of($total),
            'collected' => Money::of($collected),
            'outstanding' => Money::of($outstanding),
        ];
    }

    /**
     * @return list<array{month: string, label: string, count: int}>
     */
    private function monthlyEnrollments(Course $course, CarbonImmutable $today): array
    {
        $first = $today->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $last = $today->endOfMonth();

        $counts = Enrollment::query()
            ->where('course_id', $course->getKey())
            ->where('status', '!=', EnrollmentStatus::Rejected->value)
            ->whereBetween('enrollment_date', [$first->toDateString(), $last->toDateString()])
            ->selectRaw('SUBSTR(enrollment_date, 1, 7) as month, COUNT(*) as aggregate')
            ->groupByRaw('SUBSTR(enrollment_date, 1, 7)')
            ->toBase()
            ->pluck('aggregate', 'month');

        $months = [];
        for ($month = $first; $month->lessThanOrEqualTo($last); $month = $month->addMonthNoOverflow()) {
            $key = $month->format('Y-m');
            $months[] = [
                'month' => $key,
                'label' => $month->format('M Y'),
                'count' => (int) ($counts[$key] ?? 0),
            ];
        }

        return $months;
    }

    /**
     * Counts grouped by status, listing every enum case (0 when absent) in enum order.
     *
     * @param  list<EnrollmentStatus|BatchStatus>  $cases
     * @return list<array{status: string, label: string, count: int}>
     */
    private function countsByStatus(Builder $query, array $cases): array
    {
        $counts = $query
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return array_map(fn (EnrollmentStatus|BatchStatus $case): array => [
            'status' => $case->value,
            'label' => $case->label(),
            'count' => (int) ($counts[$case->value] ?? 0),
        ], $cases);
    }

    /** @param  list<array{status: string, label: string, count: int}>  $rows */
    private function countFor(array $rows, string $status): int
    {
        foreach ($rows as $row) {
            if ($row['status'] === $status) {
                return $row['count'];
            }
        }

        return 0;
    }
}
