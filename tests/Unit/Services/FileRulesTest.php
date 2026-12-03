<?php

namespace Tests\Unit\Services;

use App\Services\Settings\SettingsService;
use App\Support\FileRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

class FileRulesTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/file-rules-'.uniqid());
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_document_rules(): void
    {
        $rules = FileRules::document();

        $this->assertSame('file', $rules[0]);
        $this->assertSame('mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip', $rules[1]);
        $this->assertSame('extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,zip', $rules[3]);
        $this->assertSame('max:20480', $rules[4]);

        $mimeTypes = explode(',', substr($rules[2], strlen('mimetypes:')));
        foreach ([
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
        ] as $mimeType) {
            $this->assertContains($mimeType, $mimeTypes);
        }
    }

    public function test_document_rules_follow_settings(): void
    {
        $settings = app(SettingsService::class);
        $settings->update([
            'document_max_size_mb' => 5,
            // Anything outside the safe list is ignored even if it reaches the database.
            'allowed_document_types' => ['pdf', 'docx', 'exe'],
        ]);

        $rules = FileRules::document();

        $this->assertSame('mimes:pdf,docx,zip', $rules[1]);
        $this->assertStringNotContainsString('application/vnd.ms-excel', $rules[2]);
        $this->assertSame('extensions:pdf,docx', $rules[3]);
        $this->assertSame('max:5120', $rules[4]);
    }

    public function test_image_rules(): void
    {
        $this->assertSame([
            'file',
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:image/jpeg,image/png,image/webp',
            'extensions:jpg,jpeg,png,webp',
            'max:2048',
        ], FileRules::image());

        app(SettingsService::class)->set('image_max_size_mb', 4);
        $this->assertSame('max:4096', FileRules::image()[4]);
    }

    public function test_expense_document_rules(): void
    {
        $rules = FileRules::expenseDocument();

        $this->assertSame('extensions:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx', $rules[3]);
        $this->assertSame('max:20480', $rules[4]);
        $this->assertStringContainsString('image/jpeg', $rules[2]);
    }

    public function test_real_documents_pass(): void
    {
        $this->assertTrue($this->passes(FileRules::document(), $this->pdf('outline.pdf')));
        $this->assertTrue($this->passes(FileRules::document(), $this->xlsx('marks.xlsx')));
        $this->assertTrue($this->passes(FileRules::document(), $this->zip('handouts.zip')));
        $this->assertTrue($this->passes(FileRules::document(), $this->docx('notes.docx')));

        $this->assertTrue($this->passes(FileRules::expenseDocument(), $this->pdf('bill.pdf')));
        $this->assertTrue($this->passes(FileRules::expenseDocument(), $this->xlsx('bill.xlsx')));
        $this->assertTrue($this->passes(FileRules::expenseDocument(), $this->docx('bill.docx')));
        $this->assertTrue($this->passes(FileRules::expenseDocument(), UploadedFile::fake()->image('receipt.jpg')));
    }

    public function test_php_script_renamed_to_pdf_is_rejected(): void
    {
        $path = $this->directory.'/invoice.pdf';
        file_put_contents($path, "<?php system(\$_GET['cmd']); ?>");
        $upload = new UploadedFile($path, 'invoice.pdf', 'application/pdf', null, true);

        $validator = Validator::make(['file' => $upload], ['file' => FileRules::document()]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('file', $validator->errors()->toArray());
        $this->assertFalse($this->passes(FileRules::expenseDocument(), $upload));
        $this->assertFalse($this->passes(FileRules::image(), $upload));
    }

    public function test_php_extension_is_rejected_even_with_pdf_content(): void
    {
        $path = $this->directory.'/real.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $this->assertFalse($this->passes(FileRules::document(), new UploadedFile($path, 'shell.php', 'application/pdf', null, true)));
        $this->assertFalse($this->passes(FileRules::document(), new UploadedFile($path, 'setup.exe', 'application/pdf', null, true)));
    }

    public function test_disallowed_types_are_rejected(): void
    {
        $this->assertFalse($this->passes(FileRules::image(), $this->pdf('logo.pdf')));
        $this->assertFalse($this->passes(FileRules::expenseDocument(), $this->zip('bills.zip')));

        $text = $this->directory.'/notes.txt';
        file_put_contents($text, 'plain text notes');
        $this->assertFalse($this->passes(FileRules::document(), new UploadedFile($text, 'notes.txt', 'text/plain', null, true)));

        $svg = $this->directory.'/logo.svg';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->assertFalse($this->passes(FileRules::image(), new UploadedFile($svg, 'logo.svg', 'image/svg+xml', null, true)));
    }

    public function test_size_limits_are_enforced(): void
    {
        $this->assertFalse($this->passes(FileRules::document(), UploadedFile::fake()->create('big.pdf', 20 * 1024 + 1, 'application/pdf')));
        $this->assertTrue($this->passes(FileRules::document(), UploadedFile::fake()->create('ok.pdf', 20 * 1024, 'application/pdf')));
        $this->assertFalse($this->passes(FileRules::image(), UploadedFile::fake()->image('big.png')->size(2 * 1024 + 1)));
    }

    /** @param  list<string>  $rules */
    private function passes(array $rules, UploadedFile $file): bool
    {
        return Validator::make(['file' => $file], ['file' => $rules])->passes();
    }

    private function pdf(string $name): UploadedFile
    {
        $path = $this->directory.'/'.$name;
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function xlsx(string $name): UploadedFile
    {
        $path = $this->directory.'/'.$name;
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Marks');
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function docx(string $name): UploadedFile
    {
        $path = $this->directory.'/'.$name;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>');
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    private function zip(string $name): UploadedFile
    {
        $path = $this->directory.'/'.$name;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'Course handouts');
        $zip->close();

        return new UploadedFile($path, $name, 'application/zip', null, true);
    }
}
