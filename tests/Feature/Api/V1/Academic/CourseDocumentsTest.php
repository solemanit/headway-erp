<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CourseDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

    private const string DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->course = Course::factory()->create();
    }

    /** Acts as a user of $role whose employee record teaches $course (when given). */
    private function actingAsInstructorOf(?Course $course, string $role = 'Instructor', array $permissions = []): User
    {
        $user = $permissions === [] ? $this->actingAsRole($role) : $this->actingAsUserWithPermissions($permissions);
        $employee = Employee::factory()->instructor()->create(['user_id' => $user->id]);
        $course?->update(['instructor_id' => $employee->id]);

        return $user;
    }

    /** A document whose file really exists on the private disk. */
    private function storedDocument(array $attributes = [], string $content = self::PDF): CourseDocument
    {
        $document = CourseDocument::factory()->for($this->course)->create(array_merge([
            'original_name' => 'Course Outline.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($content),
        ], $attributes));
        Storage::disk('local')->put($document->file_path, $content);

        return $document;
    }

    /** @param  array<string, mixed>  $data */
    private function upload(Course $course, array $data): TestResponse
    {
        return $this->post("/api/v1/courses/{$course->id}/documents", $data, ['Accept' => 'application/json']);
    }

    // ------------------------------------------------------------------- upload

    public function test_guests_are_rejected(): void
    {
        $document = $this->storedDocument();

        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/documents"), 401);
        $this->assertApiError($this->upload($this->course, ['files' => [UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]]), 401);
        $this->assertApiError($this->getJson("/api/v1/course-documents/{$document->id}/download"), 401);
        $this->assertApiError($this->deleteJson("/api/v1/course-documents/{$document->id}"), 401);
    }

    public function test_several_documents_can_be_uploaded_at_once(): void
    {
        $user = $this->actingAsRole('Course Coordinator');
        $module = CourseModule::factory()->for($this->course)->create();

        $response = $this->upload($this->course, [
            'files' => [
                UploadedFile::fake()->createWithContent('Course Outline.pdf', self::PDF),
                UploadedFile::fake()->create('lab-manual.docx', 120, self::DOCX_MIME),
            ],
            'titles' => ['', 'Lab Manual v1'],
            'description' => 'Week 1 material',
            'course_module_id' => $module->id,
        ]);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', '2 documents uploaded successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Course Outline')
            ->assertJsonPath('data.0.original_name', 'Course Outline.pdf')
            ->assertJsonPath('data.0.extension', 'pdf')
            ->assertJsonPath('data.0.mime_type', 'application/pdf')
            ->assertJsonPath('data.0.size_bytes', strlen(self::PDF))
            ->assertJsonPath('data.0.version', 1)
            ->assertJsonPath('data.0.description', 'Week 1 material')
            ->assertJsonPath('data.0.module', ['id' => $module->id, 'title' => $module->title])
            ->assertJsonPath('data.0.course.id', $this->course->id)
            ->assertJsonPath('data.0.uploader', ['id' => $user->id, 'name' => $user->name])
            ->assertJsonPath('data.0.previewable', true)
            ->assertJsonPath('data.1.title', 'Lab Manual v1')
            ->assertJsonPath('data.1.size_bytes', 120 * 1024)
            ->assertJsonPath('data.1.size_label', '120.0 KB')
            ->assertJsonPath('data.1.previewable', false)
            ->assertJsonPath('data.1.preview_url', null)
            ->assertJsonPath('data.1.can', ['edit' => true, 'replace' => true, 'delete' => true]);

        $pdf = CourseDocument::where('title', 'Course Outline')->sole();
        $this->assertStringStartsWith("course-documents/{$this->course->id}/", $pdf->file_path);
        Storage::disk('local')->assertExists($pdf->file_path);
        $this->assertSame(self::PDF, Storage::disk('local')->get($pdf->file_path));
        $this->assertSame($user->id, $pdf->uploaded_by);
        $response->assertJsonPath('data.0.download_url', route('api.v1.course-documents.download', ['document' => $pdf->id]))
            ->assertJsonPath('data.0.preview_url', route('api.v1.course-documents.preview', ['document' => $pdf->id]));
        $this->assertArrayNotHasKey('file_path', $response->json('data.0'));
        $this->assertStringNotContainsString($pdf->file_path, (string) $response->getContent());
        $this->assertSame(2, AuditLog::where('event', 'created')->where('auditable_type', $pdf->getMorphClass())->count());
    }

    public function test_single_upload_without_module(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiSuccess($this->upload($this->course, ['files' => [UploadedFile::fake()->createWithContent('slides.pdf', self::PDF)]]), 201)
            ->assertJsonPath('message', 'Document uploaded successfully.')
            ->assertJsonPath('data.0.title', 'slides')
            ->assertJsonPath('data.0.course_module_id', null)
            ->assertJsonPath('data.0.module', null);
    }

    public function test_upload_validation(): void
    {
        $this->actingAsRole('Administrator');
        $foreignModule = CourseModule::factory()->create();

        $this->assertApiError($this->upload($this->course, []), 422)->assertJsonValidationErrors('files');

        $tooMany = array_map(fn (int $i) => UploadedFile::fake()->createWithContent("f{$i}.pdf", self::PDF), range(1, 11));
        $this->assertApiError($this->upload($this->course, ['files' => $tooMany]), 422)->assertJsonValidationErrors('files');

        $this->assertApiError($this->upload($this->course, ['files' => [
            UploadedFile::fake()->createWithContent('ok.pdf', self::PDF),
            UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
            UploadedFile::fake()->create('shell.php', 1, 'application/pdf'),
        ]]), 422)->assertJsonValidationErrors(['files.1', 'files.2']);

        $response = $this->upload($this->course, [
            'files' => [UploadedFile::fake()->createWithContent('ok.pdf', self::PDF)],
            'course_module_id' => $foreignModule->id,
            'titles' => [str_repeat('t', 201)],
        ]);
        $this->assertApiError($response, 422)->assertJsonValidationErrors(['course_module_id', 'titles.0']);
        $this->assertSame('The selected module does not belong to this course.', $response->json('errors.course_module_id.0'));

        $this->assertSame(0, CourseDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_requires_course_documents_create(): void
    {
        $this->actingAsUserWithPermissions(['course_documents.view', 'courses.edit']);

        $this->assertApiError($this->upload($this->course, ['files' => [UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]]), 403);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_routes_are_rate_limited(): void
    {
        foreach (['api.v1.courses.documents.store', 'api.v1.course-documents.replace'] as $name) {
            $this->assertContains('throttle:uploads', app('router')->getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    // -------------------------------------------------------- instructor scoping

    public function test_instructor_manages_documents_of_their_own_courses_only(): void
    {
        $this->actingAsInstructorOf($this->course);
        $otherCourse = Course::factory()->withStaff()->create();
        $unassignedCourse = Course::factory()->create(['instructor_id' => null]);

        $this->upload($this->course, ['files' => [UploadedFile::fake()->createWithContent('mine.pdf', self::PDF)]])->assertCreated()
            ->assertJsonPath('data.0.can', ['edit' => true, 'replace' => true, 'delete' => false]);

        $this->assertApiError($this->upload($otherCourse, ['files' => [UploadedFile::fake()->createWithContent('theirs.pdf', self::PDF)]]), 403)
            ->assertJsonPath('message', 'You can only manage documents of courses you teach.');
        $this->assertApiError($this->upload($unassignedCourse, ['files' => [UploadedFile::fake()->createWithContent('none.pdf', self::PDF)]]), 403);

        $own = CourseDocument::where('course_id', $this->course->id)->sole();
        $foreign = CourseDocument::factory()->for($otherCourse)->create();

        $this->putJson("/api/v1/course-documents/{$own->id}", ['title' => 'Updated outline'])->assertOk();
        $this->assertApiError($this->putJson("/api/v1/course-documents/{$foreign->id}", ['title' => 'Hijacked']), 403);
        $this->assertApiError($this->post("/api/v1/course-documents/{$foreign->id}/replace", [
            'file' => UploadedFile::fake()->createWithContent('v2.pdf', self::PDF),
        ], ['Accept' => 'application/json']), 403);

        // Instructors may read every course's documents, but cannot delete (no course_documents.delete).
        $this->getJson("/api/v1/courses/{$otherCourse->id}/documents")->assertOk()
            ->assertJsonPath('data.0.can', ['edit' => false, 'replace' => false, 'delete' => false]);
        $this->assertApiError($this->deleteJson("/api/v1/course-documents/{$own->id}"), 403);
    }

    public function test_instructor_without_a_linked_employee_cannot_upload(): void
    {
        $this->actingAsRole('Instructor');
        $this->course->update(['instructor_id' => Employee::factory()->instructor()->create()->id]);

        $this->assertApiError($this->upload($this->course, ['files' => [UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]]), 403);
    }

    public function test_delete_permission_without_courses_edit_is_scoped_to_taught_courses(): void
    {
        $this->actingAsInstructorOf($this->course, permissions: ['course_documents.view', 'course_documents.delete']);
        $own = $this->storedDocument();
        $foreign = CourseDocument::factory()->for(Course::factory()->withStaff()->create())->create();

        $this->assertApiError($this->deleteJson("/api/v1/course-documents/{$foreign->id}"), 403);
        $this->deleteJson("/api/v1/course-documents/{$own->id}")->assertOk();
        $this->assertSoftDeleted($own);
    }

    // -------------------------------------------------------------------- listing

    public function test_documents_are_listed_with_filters_and_search(): void
    {
        $this->actingAsRole('Instructor');
        $intro = CourseModule::factory()->for($this->course)->create();
        $lab = CourseModule::factory()->for($this->course)->create();
        $outline = CourseDocument::factory()->forModule($intro)->create(['title' => 'Course Outline', 'original_name' => 'outline.pdf']);
        $manual = CourseDocument::factory()->for($this->course)->create(['title' => 'Lab Manual', 'original_name' => 'manual-v3.docx']);
        $brief = CourseDocument::factory()->forModule($lab)->create(['title' => 'Assignment Brief', 'original_name' => 'brief.pdf']);
        CourseDocument::factory()->for($this->course)->create(['title' => 'Removed'])->delete();
        CourseDocument::factory()->create(['title' => 'Other course outline']);

        $ids = fn (string $query = ''): array => array_column(
            $this->getJson("/api/v1/courses/{$this->course->id}/documents?{$query}")->assertOk()->json('data'),
            'id',
        );

        $this->assertSame([$brief->id, $manual->id, $outline->id], $ids());
        $this->assertSame([$outline->id], $ids("filter[course_module_id]={$intro->id}"));
        $this->assertSame([$manual->id], $ids('filter[course_module_id]=none'));
        $this->assertSame([$outline->id], $ids('search=outline'));
        $this->assertSame([$manual->id], $ids('search=manual-v3'));
        $this->assertSame([$brief->id, $outline->id, $manual->id], $ids('sort=title'));

        $this->getJson("/api/v1/courses/{$this->course->id}/documents?per_page=2")
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.module.id', $lab->id)
            ->assertJsonPath('data.0.course.code', $this->course->code);

        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/documents?filter[course_module_id]=abc"), 422)
            ->assertJsonValidationErrors('filter.course_module_id');
        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/documents?sort=file_path"), 400);
    }

    public function test_listing_requires_course_documents_view(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);

        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/documents"), 403);
    }

    // --------------------------------------------------------- download & preview

    public function test_document_can_be_downloaded_with_its_original_name(): void
    {
        $this->actingAsUserWithPermissions(['course_documents.view']);
        $document = $this->storedDocument();

        $response = $this->get("/api/v1/course-documents/{$document->id}/download");

        $response->assertOk()->assertDownload('Course Outline.pdf');
        $this->assertSame(self::PDF, $response->streamedContent());
    }

    public function test_download_errors(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);
        $document = $this->storedDocument();
        $this->assertApiError($this->getJson("/api/v1/course-documents/{$document->id}/download"), 403);

        $this->actingAsUserWithPermissions(['course_documents.view']);
        $missingFile = CourseDocument::factory()->for($this->course)->create();
        $this->assertApiError($this->getJson("/api/v1/course-documents/{$missingFile->id}/download"), 404);
        $this->assertApiError($this->getJson('/api/v1/course-documents/999999/download'), 404);

        $this->course->delete();
        $this->assertApiError($this->getJson("/api/v1/course-documents/{$document->id}/download"), 404);
    }

    public function test_pdf_can_be_previewed_inline(): void
    {
        $this->actingAsUserWithPermissions(['course_documents.view']);
        $document = $this->storedDocument();

        $response = $this->get("/api/v1/course-documents/{$document->id}/preview");

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(self::PDF, $response->streamedContent());
    }

    public function test_office_documents_cannot_be_previewed(): void
    {
        $this->actingAsUserWithPermissions(['course_documents.view']);
        $document = $this->storedDocument(['original_name' => 'manual.docx', 'mime_type' => self::DOCX_MIME, 'extension' => 'docx'], 'PK-docx');

        $this->assertApiError($this->getJson("/api/v1/course-documents/{$document->id}/preview"), 422)
            ->assertJsonPath('code', 'preview_unsupported');
    }

    // ---------------------------------------------------------------- update

    public function test_metadata_can_be_updated(): void
    {
        $this->actingAsRole('Course Coordinator');
        $document = $this->storedDocument();
        $module = CourseModule::factory()->for($this->course)->create();
        $foreignModule = CourseModule::factory()->create();

        $this->assertApiSuccess($this->putJson("/api/v1/course-documents/{$document->id}", [
            'title' => '  Course   Outline 2027 ',
            'description' => 'Revised outline',
            'course_module_id' => $module->id,
        ]))
            ->assertJsonPath('message', 'Document updated successfully.')
            ->assertJsonPath('data.title', 'Course Outline 2027')
            ->assertJsonPath('data.description', 'Revised outline')
            ->assertJsonPath('data.module.id', $module->id)
            ->assertJsonPath('data.version', 1);

        $this->assertApiError($this->putJson("/api/v1/course-documents/{$document->id}", [
            'title' => '',
            'course_module_id' => $foreignModule->id,
        ]), 422)->assertJsonValidationErrors(['title', 'course_module_id']);

        $this->putJson("/api/v1/course-documents/{$document->id}", ['title' => 'Outline', 'course_module_id' => null])
            ->assertOk()
            ->assertJsonPath('data.course_module_id', null);
    }

    public function test_update_requires_course_documents_edit(): void
    {
        $this->actingAsUserWithPermissions(['course_documents.view', 'courses.edit']);
        $document = $this->storedDocument();

        $this->assertApiError($this->putJson("/api/v1/course-documents/{$document->id}", ['title' => 'Nope']), 403);
    }

    // --------------------------------------------------------------- replace

    public function test_file_can_be_replaced_with_a_new_version(): void
    {
        $user = $this->actingAsRole('Course Coordinator');
        $document = $this->storedDocument();
        $oldPath = $document->file_path;

        $response = $this->post("/api/v1/course-documents/{$document->id}/replace", [
            'file' => UploadedFile::fake()->create('Course Outline v2.docx', 50, self::DOCX_MIME),
        ], ['Accept' => 'application/json']);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Document replaced successfully.')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.title', $document->title)
            ->assertJsonPath('data.original_name', 'Course Outline v2.docx')
            ->assertJsonPath('data.extension', 'docx')
            ->assertJsonPath('data.size_bytes', 50 * 1024)
            ->assertJsonPath('data.previewable', false)
            ->assertJsonPath('data.uploader.id', $user->id);

        $document->refresh();
        $this->assertNotSame($oldPath, $document->file_path);
        $this->assertStringStartsWith("course-documents/{$this->course->id}/", $document->file_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($document->file_path);

        $audit = AuditLog::where('event', 'course_document.replaced')->sole();
        $this->assertSame($document->id, $audit->auditable_id);
        $this->assertSame(1, $audit->old_values['version']);
        $this->assertSame('Course Outline.pdf', $audit->old_values['original_name']);
        $this->assertSame(2, $audit->new_values['version']);
        $this->assertSame('Course Outline v2.docx', $audit->new_values['original_name']);
        $this->assertSame(['course_id' => $this->course->id], $audit->meta);

        $this->post("/api/v1/course-documents/{$document->id}/replace", [
            'file' => UploadedFile::fake()->createWithContent('v3.pdf', self::PDF),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.version', 3);
    }

    public function test_replace_validation_keeps_the_current_file(): void
    {
        $this->actingAsRole('Course Coordinator');
        $document = $this->storedDocument();

        $this->assertApiError($this->post("/api/v1/course-documents/{$document->id}/replace", [
            'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
        ], ['Accept' => 'application/json']), 422)->assertJsonValidationErrors('file');
        $this->assertApiError($this->post("/api/v1/course-documents/{$document->id}/replace", [], ['Accept' => 'application/json']), 422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(1, $document->fresh()->version);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    // ---------------------------------------------------------------- delete

    public function test_document_is_soft_deleted_and_its_file_removed(): void
    {
        $this->actingAsRole('Course Coordinator');
        $document = $this->storedDocument();

        $this->assertApiSuccess($this->deleteJson("/api/v1/course-documents/{$document->id}"))
            ->assertJsonPath('message', 'Document deleted.');

        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertMissing($document->file_path);
        $this->assertSame(1, AuditLog::where('event', 'soft_deleted')->where('auditable_id', $document->id)->where('auditable_type', $document->getMorphClass())->count());
        $audit = AuditLog::where('event', 'course_document.deleted')->sole();
        $this->assertSame(['course_id' => $this->course->id, 'file_deleted' => true], $audit->meta);

        $this->assertApiError($this->getJson("/api/v1/course-documents/{$document->id}/download"), 404);
        $this->assertApiError($this->deleteJson("/api/v1/course-documents/{$document->id}"), 404);
    }

    public function test_delete_requires_course_documents_delete(): void
    {
        $this->actingAsRole('Manager');
        $document = $this->storedDocument();

        $this->assertApiError($this->deleteJson("/api/v1/course-documents/{$document->id}"), 403);
        $this->assertNotSoftDeleted($document);
        Storage::disk('local')->assertExists($document->file_path);
    }
}
