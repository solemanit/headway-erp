<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\Documents\PdfService;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class PdfServiceTest extends TestCase
{
    use RefreshDatabase;

    private PdfService $pdf;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->pdf = app(PdfService::class);
    }

    public function test_render_returns_an_inline_pdf_response(): void
    {
        $response = $this->pdf->render('pdf.generic-report', $this->reportData(), 'Course List');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Course List.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_render_can_force_a_download(): void
    {
        $response = $this->pdf->render('pdf.generic-report', $this->reportData(), 'receipt.pdf', true);

        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('receipt.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_render_to_string_returns_pdf_bytes(): void
    {
        $bytes = $this->pdf->renderToString('pdf.generic-report', $this->reportData());

        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertStringContainsString('%%EOF', $bytes);
    }

    public function test_a4_portrait_by_default_and_landscape_on_request(): void
    {
        $portrait = $this->pdf->renderToString('pdf.generic-report', $this->reportData());
        $landscape = $this->pdf->renderToString('pdf.generic-report', $this->reportData(), PdfService::LANDSCAPE);

        $this->assertStringContainsString('/MediaBox [0.000 0.000 595.280 841.890]', $portrait);
        $this->assertStringContainsString('/MediaBox [0.000 0.000 841.890 595.280]', $landscape);
    }

    public function test_invalid_orientation_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->pdf->renderToString('pdf.generic-report', $this->reportData(), 'sideways');
    }

    public function test_dompdf_is_locked_down(): void
    {
        $options = $this->pdf->make('pdf.generic-report', $this->reportData())->getDomPDF()->getOptions();

        $this->assertFalse($options->getIsRemoteEnabled());
        $this->assertFalse($options->getIsPhpEnabled());
        $this->assertFalse($options->getIsJavascriptEnabled());
        $this->assertSame('DejaVu Sans', $options->getDefaultFont());
        $this->assertContains(realpath(Storage::disk('public')->path('')), $options->getChroot());
        $this->assertContains(realpath(public_path()), $options->getChroot());
    }

    public function test_long_documents_span_several_pages(): void
    {
        $rows = array_fill(0, 120, ['CRS-001', 'Web Development', 'BDT 25,000.00']);

        $pdf = $this->pdf->make('pdf.generic-report', $this->reportData($rows));

        $this->assertGreaterThan(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_layout_prints_the_institute_letterhead_and_footer(): void
    {
        $user = User::factory()->create(['name' => 'Rahim Uddin']);
        $this->actingAs($user);
        app(SettingsService::class)->update([
            'institute_name' => 'Headway IT Institute',
            'institute_tagline' => 'Learn. Build. Grow.',
            'address' => 'House 12, Road 5, Dhanmondi, Dhaka',
            'phone' => '+880 1711-000000',
            'email' => 'info@headwayit.test',
            'website' => 'https://headwayit.test',
        ]);
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 30));

        $html = view('pdf.generic-report', $this->reportData())->render();

        $this->assertStringContainsString('Headway IT Institute', $html);
        $this->assertStringContainsString('Learn. Build. Grow.', $html);
        $this->assertStringContainsString('House 12, Road 5, Dhanmondi, Dhaka', $html);
        $this->assertStringContainsString('Phone: +880 1711-000000', $html);
        $this->assertStringContainsString('Email: info@headwayit.test', $html);
        $this->assertStringContainsString('https://headwayit.test', $html);
        $this->assertStringContainsString('Generated on 01 Dec 2026 10:30 AM by Rahim Uddin', $html);
        $this->assertStringContainsString('Course List', $html);
        $this->assertStringContainsString('BDT 25,000.00', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_footer_names_the_system_when_nobody_is_signed_in(): void
    {
        $html = view('pdf.generic-report', $this->reportData())->render();

        $this->assertMatchesRegularExpression('/Generated on .+ by System/', $html);
    }

    public function test_uploaded_logo_is_embedded(): void
    {
        app(SettingsService::class)->storeLogo(UploadedFile::fake()->image('logo.png', 120, 60));
        $logoFile = Storage::disk('public')->path(app(SettingsService::class)->get('logo_path'));

        $html = view('pdf.generic-report', $this->reportData())->render();
        $bytes = $this->pdf->renderToString('pdf.generic-report', $this->reportData());

        $this->assertStringContainsString('src="'.e($logoFile).'"', $html);
        $this->assertSame(1, substr_count($bytes, '/Subtype /Image'));
    }

    public function test_filename_is_sanitized(): void
    {
        $this->assertSame('Invoice INV-2026-000001.pdf', $this->pdf->filename('Invoice INV/2026-000001'));
        $this->assertSame('receipt.pdf', $this->pdf->filename('receipt'));
        $this->assertSame('receipt.PDF', $this->pdf->filename('receipt.PDF'));
        $this->assertSame('document.pdf', $this->pdf->filename('  ..  '));
        $this->assertSame('a-b.pdf', $this->pdf->filename("a\x00\\b"));
    }

    /**
     * @param  list<list<string>>|null  $rows
     * @return array<string, mixed>
     */
    private function reportData(?array $rows = null): array
    {
        return [
            'title' => 'Course List',
            'columns' => [
                ['label' => 'Code', 'align' => 'left', 'format' => 'text'],
                ['label' => 'Name', 'align' => 'left', 'format' => 'text'],
                ['label' => 'Fee', 'align' => 'right', 'format' => 'money'],
            ],
            'rows' => $rows ?? [['CRS-001', 'Web Development', 'BDT 25,000.00']],
            'recordCount' => count($rows ?? [1]),
            'filters' => ['Status' => 'Active'],
            'summary' => [['label' => 'Total', 'value' => 'BDT 25,000.00', 'emphasis' => true]],
        ];
    }
}
