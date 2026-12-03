<?php

namespace App\Support;

use App\Exceptions\BusinessRuleException;
use App\Exports\ArrayExport;
use App\Services\Documents\PdfService;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Stringable;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UnitEnum;

/**
 * Turns a list of rows into an XLSX or PDF download for every module's
 * `GET …/export?format=xlsx|pdf` endpoint (docs/ARCHITECTURE.md §4, §12.2).
 *
 *   return ExportResponder::download($request->input('format'), 'Payments', [
 *       ['key' => 'receipt_no', 'label' => 'Receipt No'],
 *       ['key' => 'student.name', 'label' => 'Student'],
 *       ['key' => 'payment_date', 'label' => 'Date', 'format' => 'date'],
 *       ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
 *   ], $query->get(), [
 *       'filters' => ['Method' => 'bKash', 'Period' => '01 Dec 2026 - 31 Dec 2026'],
 *       'summary' => [['label' => 'Total collected', 'value' => '125000.00', 'format' => 'money', 'emphasis' => true]],
 *   ]);
 *
 * Column keys are read with data_get(), so rows may be arrays or models and keys
 * may use dot notation for loaded relations. Formats: money, number, date,
 * datetime (default: text). XLSX money/number cells are real numbers; the PDF
 * prints money as "BDT 1,250.00" and switches to landscape above 6 columns.
 */
final class ExportResponder
{
    public const array FORMATS = ['xlsx', 'pdf'];

    public const array COLUMN_FORMATS = ['text', 'money', 'number', 'date', 'datetime'];

    /**
     * @param  list<array{key: string, label: string, align?: string, format?: string}>  $columns
     * @param  iterable<mixed>  $rows
     * @param  array{filters?: array<string, mixed>, summary?: array<int|string, mixed>}  $meta
     */
    public static function download(string $format, string $title, array $columns, iterable $rows, array $meta = []): Response
    {
        $format = strtolower(trim($format));
        if (! in_array($format, self::FORMATS, true)) {
            throw new BusinessRuleException(
                'Unsupported export format.',
                422,
                ['format' => ['The format must be one of: '.implode(', ', self::FORMATS).'.']],
            );
        }

        $columns = self::normalizeColumns($columns);
        $filename = self::filename($title, $format);

        return $format === 'xlsx'
            ? self::xlsx($title, $columns, $rows, $filename)
            : self::pdf($title, $columns, $rows, $meta, $filename);
    }

    /** Maximum number of rows a single export may contain (callers may query maxRows + 1). */
    public static function maxRows(string $format): int
    {
        return $format === 'pdf'
            ? (int) config('erp.exports.pdf_max_rows', 2000)
            : (int) config('erp.exports.xlsx_max_rows', 20000);
    }

    /**
     * @param  list<array{key: string, label: string, align: string, format: string}>  $columns
     * @param  iterable<mixed>  $rows
     */
    private static function xlsx(string $title, array $columns, iterable $rows, string $filename): Response
    {
        $data = self::collect($rows, $columns, 'xlsx', fn (mixed $value, array $column) => self::excelValue($value, $column['format']));

        $types = [];
        foreach ($columns as $index => $column) {
            $types[$index] = $column['format'];
        }

        return ExcelFacade::download(
            new ArrayExport(array_column($columns, 'label'), $data, $title, $types),
            $filename,
            Excel::XLSX,
        );
    }

    /**
     * @param  list<array{key: string, label: string, align: string, format: string}>  $columns
     * @param  iterable<mixed>  $rows
     * @param  array{filters?: array<string, mixed>, summary?: array<int|string, mixed>}  $meta
     */
    private static function pdf(string $title, array $columns, iterable $rows, array $meta, string $filename): Response
    {
        $currency = (string) setting('currency_code', 'BDT');
        $dateFormat = (string) setting('date_format', 'd M Y');

        $data = self::collect(
            $rows,
            $columns,
            'pdf',
            fn (mixed $value, array $column) => self::displayValue($value, $column['format'], $currency, $dateFormat),
        );

        $orientation = count($columns) > (int) config('erp.exports.pdf_landscape_columns', 6)
            ? PdfService::LANDSCAPE
            : PdfService::PORTRAIT;

        return app(PdfService::class)->render('pdf.generic-report', [
            'title' => $title,
            'columns' => $columns,
            'rows' => $data,
            'recordCount' => count($data),
            'filters' => self::filters($meta['filters'] ?? []),
            'summary' => self::summary($meta['summary'] ?? [], $currency, $dateFormat),
        ], $filename, true, $orientation);
    }

    /**
     * @param  iterable<mixed>  $rows
     * @param  list<array{key: string, label: string, align: string, format: string}>  $columns
     * @param  callable(mixed, array{key: string, label: string, align: string, format: string}): mixed  $map
     * @return list<list<mixed>>
     */
    private static function collect(iterable $rows, array $columns, string $format, callable $map): array
    {
        $max = self::maxRows($format);
        $data = [];

        foreach ($rows as $row) {
            if (count($data) >= $max) {
                throw new BusinessRuleException(
                    'This export is limited to '.number_format($max).' rows. Narrow the filters and try again.',
                    422,
                    [],
                    'export_too_large',
                );
            }

            $cells = [];
            foreach ($columns as $column) {
                $cells[] = $map(data_get($row, $column['key']), $column);
            }
            $data[] = $cells;
        }

        return $data;
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return list<array{key: string, label: string, align: string, format: string}>
     */
    private static function normalizeColumns(array $columns): array
    {
        if ($columns === []) {
            throw new InvalidArgumentException('An export needs at least one column.');
        }

        $normalized = [];
        foreach (array_values($columns) as $column) {
            if (! is_array($column) || ! isset($column['key'])) {
                throw new InvalidArgumentException('Every export column needs a "key".');
            }

            $format = $column['format'] ?? 'text';
            if (! in_array($format, self::COLUMN_FORMATS, true)) {
                throw new InvalidArgumentException("Unsupported export column format [{$format}].");
            }

            $align = $column['align'] ?? (in_array($format, ['money', 'number'], true) ? 'right' : 'left');
            if (! in_array($align, ['left', 'center', 'right'], true)) {
                $align = 'left';
            }

            $normalized[] = [
                'key' => (string) $column['key'],
                'label' => (string) ($column['label'] ?? Str::headline((string) $column['key'])),
                'align' => $align,
                'format' => $format,
            ];
        }

        return $normalized;
    }

    private static function excelValue(mixed $value, string $format): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($format) {
            'money' => is_numeric($value) ? (float) Money::of($value) : self::text($value),
            'number' => is_numeric($value) ? $value + 0 : self::text($value),
            'date' => ($date = self::date($value)) !== null ? floor((float) ExcelDate::PHPToExcel($date->startOfDay())) : self::text($value),
            'datetime' => ($date = self::date($value)) !== null ? (float) ExcelDate::PHPToExcel($date) : self::text($value),
            default => self::text($value),
        };
    }

    private static function displayValue(mixed $value, ?string $format, string $currency, string $dateFormat): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($format) {
            'money' => is_numeric($value) ? Money::format($value, $currency) : self::text($value),
            'number' => is_numeric($value) ? self::number($value) : self::text($value),
            'date' => self::date($value)?->format($dateFormat) ?? self::text($value),
            'datetime' => self::date($value)?->format($dateFormat.' h:i A') ?? self::text($value),
            default => self::text($value),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    private static function filters(array $filters): array
    {
        $result = [];
        foreach ($filters as $label => $value) {
            $text = self::text($value);
            if ($text !== '') {
                $result[(string) $label] = $text;
            }
        }

        return $result;
    }

    /**
     * Summary as `label => value` pairs or a list of {label, value, format?, emphasis?}.
     *
     * @param  array<int|string, mixed>  $summary
     * @return list<array{label: string, value: string, emphasis: bool}>
     */
    private static function summary(array $summary, string $currency, string $dateFormat): array
    {
        $items = [];
        foreach ($summary as $label => $item) {
            if (is_array($item) && array_key_exists('label', $item)) {
                $items[] = [
                    'label' => (string) $item['label'],
                    'value' => self::displayValue($item['value'] ?? null, $item['format'] ?? null, $currency, $dateFormat),
                    'emphasis' => (bool) ($item['emphasis'] ?? false),
                ];
            } else {
                $items[] = ['label' => (string) $label, 'value' => self::text($item), 'emphasis' => false];
            }
        }

        return $items;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private static function number(int|float|string $value): string
    {
        $value = (string) $value;
        $decimals = str_contains($value, '.') ? min(strlen(rtrim(explode('.', $value)[1], '0')), 4) : 0;

        return number_format((float) $value, $decimals);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof BackedEnum && method_exists($value, 'label') => (string) $value->label(),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            is_bool($value) => $value ? 'Yes' : 'No',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_array($value) => implode(', ', array_map(self::text(...), $value)),
            is_scalar($value), $value instanceof Stringable => (string) $value,
            default => '',
        };
    }

    private static function filename(string $title, string $format): string
    {
        $slug = Str::slug($title);

        return ($slug !== '' ? $slug : 'export').'-'.CarbonImmutable::now()->format('Ymd-His').'.'.$format;
    }
}
