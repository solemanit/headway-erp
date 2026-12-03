<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Students\ExportStudentsRequest;
use App\Models\Student;
use App\Services\Students\StudentQueryService;
use App\Services\Students\StudentRegistrationFormService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Student register export (students.export) and the printable registration form (students.print). */
class StudentDocumentController extends ApiController
{
    public function __construct(
        private readonly StudentQueryService $queries,
        private readonly StudentRegistrationFormService $registrationForms,
    ) {}

    /** GET /students/export?format=xlsx|pdf (+ the list's search, filters and sort) */
    public function export(ExportStudentsRequest $request): Response
    {
        $this->authorize('export', Student::class);

        return $this->queries->export($request, $request->exportFormat());
    }

    /** GET /students/{student}/registration-pdf (inline; ?download=1 for an attachment) */
    public function registrationPdf(Request $request, Student $student): Response
    {
        $this->authorize('print', $student);

        return $this->registrationForms->render($student, $request->boolean('download'));
    }
}
