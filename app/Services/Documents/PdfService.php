<?php

namespace App\Services\Documents;

use App\Services\Settings\SettingsService;
use Barryvdh\DomPDF\PDF;
use Carbon\CarbonImmutable;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Renders Blade views to PDF with dompdf (docs/ARCHITECTURE.md §8).
 *
 * Templates extend `pdf.layouts.document`, which prints the institute header
 * from settings and a footer with "Generated on … by …"; page numbers are
 * stamped on every page after rendering. Security: remote resources, PHP and
 * JavaScript are disabled and local file access is chrooted to the public
 * storage disk and the public directory (so the uploaded logo can be embedded).
 *
 * Amounts must be printed as "BDT 1,250.00" (App\Support\Money::format) because
 * DejaVu Sans has no Taka glyph.
 */
class PdfService
{
    public const string PAPER = 'a4';

    public const string PORTRAIT = 'portrait';

    public const string LANDSCAPE = 'landscape';

    public const string FONT = 'DejaVu Sans';

    /** Variables provided to every pdf.* view by the ErpServiceProvider view composer. */
    public const array SHARED_VIEW_KEYS = ['institute', 'currencyCode', 'dateFormat', 'generatedAt', 'generatedBy'];

    public function __construct(
        private readonly Container $container,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Render a view to an HTTP response: inline (preview/print) by default,
     * or as an attachment when $download is true.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $filename, bool $download = false, string $orientation = self::PORTRAIT): Response
    {
        $pdf = $this->make($view, $data, $orientation);
        $filename = $this->filename($filename);

        $response = $download ? $pdf->download($filename) : $pdf->stream($filename);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    /**
     * Raw PDF bytes, e.g. for e-mail attachments.
     *
     * @param  array<string, mixed>  $data
     */
    public function renderToString(string $view, array $data, string $orientation = self::PORTRAIT): string
    {
        return $this->make($view, $data, $orientation)->output();
    }

    /**
     * A rendered dompdf wrapper with page numbers applied.
     *
     * @param  array<string, mixed>  $data
     */
    public function make(string $view, array $data = [], string $orientation = self::PORTRAIT): PDF
    {
        if (! in_array($orientation, [self::PORTRAIT, self::LANDSCAPE], true)) {
            throw new InvalidArgumentException("Invalid PDF orientation [{$orientation}].");
        }

        $fontCache = storage_path('fonts');
        File::ensureDirectoryExists($fontCache);

        /** @var PDF $pdf */
        $pdf = $this->container->make('dompdf.wrapper');
        $pdf->setOption([
            'defaultFont' => self::FONT,
            'defaultPaperSize' => self::PAPER,
            'defaultPaperOrientation' => $orientation,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'isHtml5ParserEnabled' => true,
            'fontDir' => $fontCache,
            'fontCache' => $fontCache,
            'chroot' => $this->chroot(),
            'dpi' => 96,
        ]);
        $pdf->setPaper(self::PAPER, $orientation);
        $pdf->loadView($view, $data);
        $institute = (string) $this->settings->get('institute_name', config('app.name'));
        $pdf->addInfo([
            'Title' => is_string($data['title'] ?? null) ? $data['title'] : $institute,
            'Author' => $institute,
            'Creator' => $institute,
        ]);
        $pdf->render();

        $this->stampPageNumbers($pdf);

        return $pdf;
    }

    /**
     * Variables shared with every pdf.* view (institute letterhead and footer).
     *
     * @return array<string, mixed>
     */
    public function sharedViewData(): array
    {
        $timezone = (string) $this->settings->get('timezone', config('app.timezone'));
        $dateFormat = (string) $this->settings->get('date_format', 'd M Y');

        return [
            'institute' => [
                'name' => (string) $this->settings->get('institute_name', config('app.name')),
                'tagline' => $this->settings->get('institute_tagline'),
                'address' => $this->settings->get('address'),
                'phone' => $this->settings->get('phone'),
                'email' => $this->settings->get('email'),
                'website' => $this->settings->get('website'),
                'logo_file' => $this->settings->localFilePath('logo_path'),
            ],
            'currencyCode' => (string) $this->settings->get('currency_code', 'BDT'),
            'dateFormat' => $dateFormat,
            'generatedAt' => CarbonImmutable::now()->setTimezone($timezone)->format($dateFormat.' h:i A'),
            'generatedBy' => Auth::user()?->name ?? 'System',
        ];
    }

    /** Safe attachment name ending in .pdf. */
    public function filename(string $filename): string
    {
        $filename = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '-', $filename), " .-\t");
        if ($filename === '') {
            $filename = 'document';
        }

        return str_ends_with(strtolower($filename), '.pdf') ? $filename : $filename.'.pdf';
    }

    /** @return list<string> */
    private function chroot(): array
    {
        $roots = [
            public_path(),
            // The live root of the public disk (also correct under Storage::fake()).
            rtrim($this->container->make('filesystem')->disk('public')->path(''), '\\/'),
        ];

        return array_values(array_unique(array_filter(array_map(
            fn (string $path) => realpath($path) ?: null,
            $roots,
        ))));
    }

    private function stampPageNumbers(PDF $pdf): void
    {
        $canvas = $pdf->getDomPDF()->getCanvas();

        $canvas->page_script(function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fontMetrics): void {
            $font = $fontMetrics->getFont(self::FONT);
            $size = 7.5;
            $text = "Page {$pageNumber} of {$pageCount}";
            $width = $fontMetrics->getTextWidth($text, $font, $size);

            // Bottom-right, aligned with the HTML footer inside the 28pt side margins.
            $canvas->text($canvas->get_width() - 28 - $width, $canvas->get_height() - 30, $text, $font, $size, [0.42, 0.45, 0.5]);
        });
    }
}
