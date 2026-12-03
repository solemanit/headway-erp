<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Generic single-sheet export: bold header row, auto-sized columns, frozen
 * header, money columns as numbers formatted with 2 decimals.
 *
 * Cell values must already be prepared (App\Support\ExportResponder does this):
 * money/number columns as int|float, date/datetime columns as Excel serial
 * numbers, everything else as strings. Strings are always written as text, so
 * codes and phone numbers keep their leading zeros and values starting with
 * "=" are never interpreted as formulas.
 */
class ArrayExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    public const string FORMAT_MONEY = '#,##0.00';

    public const string FORMAT_INTEGER = '#,##0';

    public const string FORMAT_DECIMAL = '#,##0.00';

    public const string FORMAT_DATE = 'dd mmm yyyy';

    public const string FORMAT_DATETIME = 'dd mmm yyyy hh:mm AM/PM';

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     * @param  array<int, string>  $columnTypes  zero-based column index => money|number|date|datetime
     */
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
        private readonly string $title = 'Export',
        private readonly array $columnTypes = [],
    ) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return $this->rows;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->headings;
    }

    /** Excel sheet names: max 31 characters, no []:*?/\ characters. */
    public function title(): string
    {
        $title = (string) preg_replace('/[\[\]:*?\/\\\\]+/', ' ', $this->title);
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        $title = mb_substr($title, 0, 31);

        return $title !== '' ? $title : 'Export';
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        if ($this->rows === []) {
            return [];
        }

        $lastRow = count($this->rows) + 1;
        $formats = [];

        foreach ($this->columnTypes as $index => $type) {
            $format = match ($type) {
                'money' => self::FORMAT_MONEY,
                'number' => $this->onlyIntegers($index) ? self::FORMAT_INTEGER : self::FORMAT_DECIMAL,
                'date' => self::FORMAT_DATE,
                'datetime' => self::FORMAT_DATETIME,
                default => null,
            };

            if ($format !== null) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $formats["{$letter}2:{$letter}{$lastRow}"] = $format;
            }
        }

        return $formats;
    }

    /** @return array<int|string, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => '1D2939']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F4F7']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $event->sheet->getDelegate()->freezePane('A2');
            },
        ];
    }

    /** Strings are always written as text (no number coercion, no formulas). */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** Whether a number column holds whole numbers only (integer display format). */
    private function onlyIntegers(int $index): bool
    {
        foreach ($this->rows as $row) {
            $value = $row[$index] ?? null;
            if (is_float($value) && floor($value) !== $value) {
                return false;
            }
        }

        return true;
    }
}
