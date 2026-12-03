<?php

namespace Tests\Unit\Services;

use App\Exceptions\BusinessRuleException;
use App\Services\Files\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class FileStorageServiceTest extends TestCase
{
    private FileStorageService $files;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->files = app(FileStorageService::class);
    }

    public function test_store_returns_metadata_and_uses_a_random_name(): void
    {
        $upload = UploadedFile::fake()->create('Course Outline.PDF', 120, 'application/pdf');

        $stored = $this->files->store($upload, 'course-documents/7');

        $this->assertMatchesRegularExpression('#^course-documents/7/[A-Za-z0-9]{40}\.pdf$#', $stored['path']);
        $this->assertSame('Course Outline.PDF', $stored['original_name']);
        $this->assertSame('application/pdf', $stored['mime_type']);
        $this->assertSame('pdf', $stored['extension']);
        $this->assertSame(120 * 1024, $stored['size_bytes']);
        Storage::disk('local')->assertExists($stored['path']);
        Storage::disk('public')->assertMissing($stored['path']);
    }

    public function test_store_on_the_public_disk(): void
    {
        $stored = $this->files->store(UploadedFile::fake()->image('thumb.png'), '/course-thumbnails/', 'public');

        $this->assertStringStartsWith('course-thumbnails/', $stored['path']);
        Storage::disk('public')->assertExists($stored['path']);
    }

    public function test_original_name_is_stripped_of_paths_and_control_characters(): void
    {
        $stored = $this->files->store(UploadedFile::fake()->create("../../etc/pass\x07wd.pdf", 1, 'application/pdf'), 'docs');

        $this->assertSame('passwd.pdf', $stored['original_name']);
    }

    public function test_executable_extensions_are_never_stored(): void
    {
        foreach (['shell.php', 'page.html', 'vector.svg', 'run.exe', 'script.phtml'] as $name) {
            try {
                $this->files->store(UploadedFile::fake()->create($name, 1, 'application/pdf'), 'docs');
                $this->fail("{$name} must be refused.");
            } catch (BusinessRuleException $e) {
                $this->assertSame(422, $e->status());
                $this->assertSame('file_type_blocked', $e->errorCode());
            }
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_replace_stores_the_new_file_and_deletes_the_old_one(): void
    {
        $old = $this->files->store(UploadedFile::fake()->create('v1.pdf', 10, 'application/pdf'), 'docs');

        $new = $this->files->replace($old['path'], UploadedFile::fake()->create('v2.pdf', 20, 'application/pdf'), 'docs');

        Storage::disk('local')->assertMissing($old['path']);
        Storage::disk('local')->assertExists($new['path']);
        $this->assertSame('v2.pdf', $new['original_name']);
    }

    public function test_replace_without_an_old_file(): void
    {
        $new = $this->files->replace(null, UploadedFile::fake()->create('v1.pdf', 10, 'application/pdf'), 'docs');

        Storage::disk('local')->assertExists($new['path']);
    }

    public function test_delete(): void
    {
        $stored = $this->files->store(UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'), 'docs');

        $this->files->delete(null);
        $this->files->delete('');
        $this->files->delete('docs/does-not-exist.pdf');
        Storage::disk('local')->assertExists($stored['path']);

        $this->files->delete($stored['path']);
        Storage::disk('local')->assertMissing($stored['path']);
        $this->assertFalse($this->files->exists($stored['path']));
    }

    public function test_download_streams_an_attachment_with_the_original_name(): void
    {
        Storage::disk('local')->put('docs/abc.pdf', '%PDF-1.4 test');

        $response = TestResponse::fromBaseResponse($this->files->download('docs/abc.pdf', 'Fee "Schedule".pdf'));

        $response->assertOk()->assertDownload('Fee Schedule.pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('%PDF-1.4 test', $response->streamedContent());
    }

    public function test_download_of_a_missing_file_is_not_found(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->files->download('docs/missing.pdf', 'missing.pdf');
    }

    public function test_inline_preview_for_pdf_and_images(): void
    {
        Storage::disk('local')->put('docs/abc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $response = TestResponse::fromBaseResponse($this->files->inline('docs/abc.pdf', 'Outline.pdf'));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Outline.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_inline_preview_is_refused_for_other_types(): void
    {
        Storage::disk('local')->put('docs/notes.txt', 'plain text');

        try {
            $this->files->inline('docs/notes.txt', 'notes.txt');
            $this->fail('Text files must not be previewed inline.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('preview_unsupported', $e->errorCode());
        }
    }

    public function test_public_url(): void
    {
        $this->assertNull($this->files->publicUrl(null));
        $this->assertNull($this->files->publicUrl(''));
        $this->assertSame(Storage::disk('public')->url('settings/logo.png'), $this->files->publicUrl('settings/logo.png'));
    }

    public function test_local_path_only_for_existing_files(): void
    {
        Storage::disk('public')->put('settings/logo.png', 'png');

        $this->assertSame(Storage::disk('public')->path('settings/logo.png'), $this->files->localPath('settings/logo.png'));
        $this->assertNull($this->files->localPath('settings/missing.png'));
        $this->assertNull($this->files->localPath(null));
    }
}
