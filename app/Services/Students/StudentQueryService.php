<?php

namespace App\Services\Students;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Support\ExportResponder;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read side of the student register: the filtered/sorted list (also used by
 * the export) with per-row aggregates, and the select-box options.
 *
 * Every row carries enrollments_count, active_enrollments_count and total_due
 * (Σ balance_due of unpaid / partially paid invoices) computed with correlated
 * sub-selects, so a page of students costs a single query.
 *
 * List parameters: ?search= (code, name, phone, email), filter[status],
 * filter[gender] (comma lists allowed), filter[registration_from],
 * filter[registration_to] (Y-m-d), filter[course_id], filter[batch_id]
 * (students with an enrollment there), filter[has_due] (1/0);
 * sort = student_code | name | registration_date | created_at (default -created_at).
 */
class StudentQueryService
{
    public const int SEARCH_MAX_LENGTH = 100;

    public const int OPTIONS_LIMIT = 20;

    /** @return QueryBuilder<Student> */
    public function list(Request $request): QueryBuilder
    {
        $search = $this->searchTerm($request->query('search'));

        return QueryBuilder::for($this->withAggregates(Student::query()), $request)
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::exact('gender'),
                AllowedFilter::callback('registration_from', function (Builder $query, mixed $value): void {
                    $query->where($query->qualifyColumn('registration_date'), '>=', (string) $value);
                }),
                AllowedFilter::callback('registration_to', function (Builder $query, mixed $value): void {
                    $query->where($query->qualifyColumn('registration_date'), '<=', (string) $value);
                }),
                AllowedFilter::callback('course_id', function (Builder $query, mixed $value): void {
                    $query->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->whereIn($enrollments->qualifyColumn('course_id'), $this->ids($value)));
                }),
                AllowedFilter::callback('batch_id', function (Builder $query, mixed $value): void {
                    $query->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->whereIn($enrollments->qualifyColumn('batch_id'), $this->ids($value)));
                }),
                AllowedFilter::callback('has_due', function (Builder $query, mixed $value): void {
                    $withDue = fn (Builder $invoices) => $invoices
                        ->outstanding()
                        ->where($invoices->qualifyColumn('balance_due'), '>', 0);

                    $this->truthy($value)
                        ? $query->whereHas('invoices', $withDue)
                        : $query->whereDoesntHave('invoices', $withDue);
                }),
            )
            ->allowedSorts(
                AllowedSort::field('student_code', 'students.student_code'),
                AllowedSort::field('name', 'students.name'),
                AllowedSort::field('registration_date', 'students.registration_date'),
                AllowedSort::field('created_at', 'students.created_at'),
            )
            ->defaultSort(AllowedSort::field('-created_at', 'students.created_at'))
            ->search($search)
            ->orderByDesc('students.id');
    }

    /**
     * Adds enrollments_count, active_enrollments_count and total_due sub-selects.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function withAggregates(Builder $query): Builder
    {
        return $query
            ->select($query->qualifyColumn('*'))
            ->withCount([
                'enrollments',
                'enrollments as active_enrollments_count' => fn (Builder $enrollments) => $enrollments->active(),
            ])
            ->withSum(['invoices as total_due' => fn (Builder $invoices) => $invoices->outstanding()], 'balance_due');
    }

    /**
     * Active students for the enrollment wizard's select box.
     *
     * @return Collection<int, Student>
     */
    public function options(?string $search): Collection
    {
        return Student::query()
            ->active()
            ->search($this->searchTerm($search))
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::OPTIONS_LIMIT)
            ->get(['id', 'student_code', 'name', 'phone', 'email']);
    }

    /** XLSX/PDF export of the filtered list (same parameters as the list). */
    public function export(Request $request, string $format): Response
    {
        $students = $this->list($request)
            ->limit(ExportResponder::maxRows($format) + 1)
            ->get();

        $rows = $students->map(fn (Student $student): array => [
            'student_code' => $student->student_code,
            'name' => $student->name,
            'father_name' => $student->father_name,
            'phone' => $student->phone,
            'email' => $student->email,
            'gender' => $student->gender->label(),
            'registration_date' => $student->registration_date->toDateString(),
            'status' => $student->status->label(),
            'enrollments_count' => (int) $student->getAttribute('enrollments_count'),
            'active_enrollments_count' => (int) $student->getAttribute('active_enrollments_count'),
            'total_due' => Money::of($student->getAttribute('total_due')),
        ]);

        return ExportResponder::download($format, 'Students', [
            ['key' => 'student_code', 'label' => 'Student ID'],
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'father_name', 'label' => "Father's Name"],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'gender', 'label' => 'Gender'],
            ['key' => 'registration_date', 'label' => 'Registered On', 'format' => 'date'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'enrollments_count', 'label' => 'Enrollments', 'format' => 'number'],
            ['key' => 'active_enrollments_count', 'label' => 'Active', 'format' => 'number'],
            ['key' => 'total_due', 'label' => 'Total Due', 'format' => 'money'],
        ], $rows, [
            'filters' => $this->appliedFilters($request),
            'summary' => [
                ['label' => 'Students', 'value' => (string) $rows->count(), 'format' => 'number'],
                ['label' => 'Total due', 'value' => Money::sum($rows->pluck('total_due')), 'format' => 'money', 'emphasis' => true],
            ],
        ]);
    }

    /**
     * Human-readable list of the filters applied to an export.
     *
     * @return array<string, string>
     */
    public function appliedFilters(Request $request): array
    {
        $filters = (array) $request->query('filter', []);
        $dateFormat = (string) setting('date_format', 'd M Y');
        $applied = [];

        if (filled($filters['status'] ?? null)) {
            $applied['Status'] = $this->labels(StudentStatus::class, $filters['status']);
        }
        if (filled($filters['gender'] ?? null)) {
            $applied['Gender'] = $this->labels(Gender::class, $filters['gender']);
        }
        if (is_string($filters['registration_from'] ?? null) && $filters['registration_from'] !== '') {
            $applied['Registered from'] = CarbonImmutable::parse($filters['registration_from'])->format($dateFormat);
        }
        if (is_string($filters['registration_to'] ?? null) && $filters['registration_to'] !== '') {
            $applied['Registered to'] = CarbonImmutable::parse($filters['registration_to'])->format($dateFormat);
        }
        if (filled($filters['course_id'] ?? null)) {
            $applied['Course'] = Course::withTrashed()
                ->whereKey($this->ids($filters['course_id']))
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (Course $course): string => $course->code.' · '.$course->name)
                ->implode(', ');
        }
        if (filled($filters['batch_id'] ?? null)) {
            $applied['Batch'] = Batch::withTrashed()
                ->whereKey($this->ids($filters['batch_id']))
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (Batch $batch): string => $batch->code.' · '.$batch->name)
                ->implode(', ');
        }
        if (isset($filters['has_due']) && $filters['has_due'] !== '' && $filters['has_due'] !== null) {
            $applied['Dues'] = $this->truthy($filters['has_due']) ? 'With outstanding dues' : 'No outstanding dues';
        }

        $search = $this->searchTerm($request->query('search'));
        if ($search !== '') {
            $applied['Search'] = $search;
        }

        return $applied;
    }

    private function searchTerm(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, self::SEARCH_MAX_LENGTH) : '';
    }

    /** @return list<int> */
    private function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_map('intval', array_filter($values, fn (mixed $id): bool => is_numeric($id)))));
    }

    private function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    /**
     * @param  class-string<StudentStatus|Gender>  $enum
     */
    private function labels(string $enum, mixed $value): string
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        return collect($values)
            ->map(fn (mixed $item): ?string => $enum::tryFrom(trim((string) $item))?->label())
            ->filter()
            ->implode(', ');
    }
}
