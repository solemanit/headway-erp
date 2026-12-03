<?php

namespace Tests\Unit\Services;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Services\Settings\SettingsService;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ExportResponderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed>|null */
    private ?array $reportData = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:30:00'));
    }

    public function test_xlsx_download(): void
    {
        $response = ExportResponder::download('xlsx', 'Student Payments', $this->columns(), $this->rows());

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            'attachment; filename=student-payments-20261201-103000.xlsx',
            $response->headers->get('Content-Disposition'),
        );

        $sheet = $this->sheet($response);

        $this->assertSame('Student Payments', $sheet->getTitle());
        $this->assertSame(['Receipt', 'Student', 'Phone', 'Date', 'Amount', 'Installments', 'Status', 'Verified', 'Note'], $sheet->rangeToArray('A1:I1')[0]);
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('A2', $sheet->getFreezePane());
        $this->assertSame(3, $sheet->getHighestRow());
    }

    public function test_xlsx_cells_are_typed(): void
    {
        $sheet = $this->sheet(ExportResponder::download('xlsx', 'Payments', $this->columns(), $this->rows()));

        // Money: real numbers with a 2-decimal format.
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
        $this->assertEqualsWithDelta(1250.5, $sheet->getCell('E2')->getValue(), 0.0001);
        $this->assertSame('#,##0.00', $sheet->getStyle('E2')->getNumberFormat()->getFormatCode());
        $this->assertSame('1,250.50', $sheet->getCell('E2')->getFormattedValue());

        // Dates: real Excel dates.
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D2')->getDataType());
        $this->assertSame('2026-12-01', ExcelDate::excelToDateTimeObject($sheet->getCell('D2')->getValue())->format('Y-m-d'));
        $this->assertSame('dd mmm yyyy', $sheet->getStyle('D2')->getNumberFormat()->getFormatCode());

        // Numbers: integers keep an integer format.
        $this->assertSame(3, $sheet->getCell('F2')->getValue());
        $this->assertSame('#,##0', $sheet->getStyle('F2')->getNumberFormat()->getFormatCode());

        // Text stays text: leading zeros kept, formulas never evaluated.
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
        $this->assertSame('01712345678', $sheet->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('I2')->getDataType());
        $this->assertSame('=HYPERLINK("http://evil.test")', $sheet->getCell('I2')->getValue());

        // Nested keys, enums and booleans.
        $this->assertSame('Karim Ahmed', $sheet->getCell('B2')->getValue());
        $this->assertSame('Active', $sheet->getCell('G2')->getValue());
        $this->assertSame('Yes', $sheet->getCell('H2')->getValue());
        $this->assertSame('No', $sheet->getCell('H3')->getValue());

        // Nulls are empty cells (zero is still written as zero).
        $this->assertNull($sheet->getCell('C3')->getValue());
        $this->assertEqualsWithDelta(0.0, $sheet->getCell('E3')->getValue(), 0.0001);
    }

    public function test_sheet_title_is_made_excel_safe(): void
    {
        $sheet = $this->sheet(ExportResponder::download('xlsx', 'Income [Jan/Feb]: a very long report title', $this->columns(), []));

        $this->assertSame('Income Jan Feb a very long repo', $sheet->getTitle());
        $this->assertSame(1, $sheet->getHighestRow());
    }

    public function test_pdf_download_with_formatted_values(): void
    {
        $this->captureReport();
        app(SettingsService::class)->set('date_format', 'd/m/Y');

        $response = ExportResponder::download('pdf', 'Student Payments', array_slice($this->columns(), 0, 6), $this->rows(), [
            'filters' => ['Status' => 'Active', 'Empty' => null, 'Methods' => ['Cash', 'bKash']],
            'summary' => [
                ['label' => 'Total collected', 'value' => '1250.5', 'format' => 'money', 'emphasis' => true],
                'Receipts' => 2,
            ],
        ]);

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=student-payments-20261201-103000.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('/MediaBox [0.000 0.000 595.280 841.890]', (string) $response->getContent());

        $this->assertSame('Student Payments', $this->reportData['title']);
        $this->assertSame(2, $this->reportData['recordCount']);
        $this->assertSame(['RCT-2026-000001', 'Karim Ahmed', '01712345678', '01/12/2026', 'BDT 1,250.50', '3'], $this->reportData['rows'][0]);
        $this->assertSame(['RCT-2026-000002', 'Nadia Islam', '', '02/12/2026', 'BDT 0.00', '1,200'], $this->reportData['rows'][1]);
        $this->assertSame('right', $this->reportData['columns'][4]['align']);
        $this->assertSame('left', $this->reportData['columns'][0]['align']);
        $this->assertSame(['Status' => 'Active', 'Methods' => 'Cash, bKash'], $this->reportData['filters']);
        $this->assertSame([
            ['label' => 'Total collected', 'value' => 'BDT 1,250.50', 'emphasis' => true],
            ['label' => 'Receipts', 'value' => '2', 'emphasis' => false],
        ], $this->reportData['summary']);
    }

    public function test_pdf_switches_to_landscape_above_six_columns(): void
    {
        $response = ExportResponder::download('pdf', 'Payments', $this->columns(), $this->rows());

        $this->assertStringContainsString('/MediaBox [0.000 0.000 841.890 595.280]', (string) $response->getContent());
    }

    public function test_unsupported_format_is_rejected(): void
    {
        try {
            ExportResponder::download('csv', 'Payments', $this->columns(), $this->rows());
            $this->fail('csv must be rejected.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(422, $e->status());
            $this->assertArrayHasKey('format', $e->errors());
        }
    }

    public function test_row_limit_is_enforced(): void
    {
        config(['erp.exports.pdf_max_rows' => 1]);

        $this->assertSame(1, ExportResponder::maxRows('pdf'));
        $this->assertSame(20000, ExportResponder::maxRows('xlsx'));

        try {
            ExportResponder::download('pdf', 'Payments', $this->columns(), $this->rows());
            $this->fail('The row limit must be enforced.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('export_too_large', $e->errorCode());
        }
    }

    public function test_invalid_column_definitions_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ExportResponder::download('xlsx', 'Payments', [['key' => 'amount', 'label' => 'Amount', 'format' => 'currency']], []);
    }

    /** @return list<array<string, string>> */
    private function columns(): array
    {
        return [
            ['key' => 'receipt_no', 'label' => 'Receipt'],
            ['key' => 'student.name', 'label' => 'Student'],
            ['key' => 'student.phone', 'label' => 'Phone'],
            ['key' => 'payment_date', 'label' => 'Date', 'format' => 'date'],
            ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
            ['key' => 'installments', 'label' => 'Installments', 'format' => 'number'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'verified', 'label' => 'Verified'],
            ['key' => 'note', 'label' => 'Note'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            [
                'receipt_no' => 'RCT-2026-000001',
                'student' => ['name' => 'Karim Ahmed', 'phone' => '01712345678'],
                'payment_date' => CarbonImmutable::parse('2026-12-01'),
                'amount' => '1250.50',
                'installments' => 3,
                'status' => UserStatus::Active,
                'verified' => true,
                'note' => '=HYPERLINK("http://evil.test")',
            ],
            [
                'receipt_no' => 'RCT-2026-000002',
                'student' => ['name' => 'Nadia Islam', 'phone' => null],
                'payment_date' => '2026-12-02',
                'amount' => '0.00',
                'installments' => '1200',
                'status' => UserStatus::Inactive,
                'verified' => false,
                'note' => null,
            ],
        ];
    }

    private function sheet(mixed $response): Worksheet
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response);

        return IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
    }

    private function captureReport(): void
    {
        View::composer('pdf.generic-report', function ($view): void {
            $this->reportData = $view->getData();
        });
    }
}
