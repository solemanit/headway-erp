<?php

namespace App\Http\Controllers\Api\V1\HR;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\HR\UploadEmployeePhotoRequest;
use App\Http\Resources\V1\HR\EmployeeResource;
use App\Models\Employee;
use App\Services\HR\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employee photos are private files (local disk, employees/photos) served only
 * through this authorized endpoint.
 */
class EmployeePhotoController extends ApiController
{
    public function __construct(private readonly EmployeeService $employees) {}

    /** POST /employees/{employee}/photo (multipart "photo"; employees.edit; throttle:uploads) */
    public function store(UploadEmployeePhotoRequest $request, Employee $employee): JsonResponse
    {
        $this->authorize('update', $employee);

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $employee = $this->employees->storePhoto($employee, $photo);

        return $this->success(new EmployeeResource($employee), 'Photo uploaded successfully.');
    }

    /** GET /employees/{employee}/photo — inline image (employees.view); 404 when there is no photo. */
    public function show(Employee $employee): StreamedResponse
    {
        $this->authorize('view', $employee);

        return $this->employees->photoResponse($employee);
    }
}
