<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\BatchIndexRequest;
use App\Http\Requests\Api\V1\Academic\BatchOptionsRequest;
use App\Http\Requests\Api\V1\Academic\BatchStatusRequest;
use App\Http\Requests\Api\V1\Academic\BatchStoreRequest;
use App\Http\Requests\Api\V1\Academic\BatchUpdateRequest;
use App\Http\Resources\V1\Academic\BatchOptionResource;
use App\Http\Resources\V1\Academic\BatchResource;
use App\Models\Batch;
use App\Models\User;
use App\Services\Academic\BatchService;
use Illuminate\Http\JsonResponse;

class BatchController extends ApiController
{
    public function __construct(private readonly BatchService $batches) {}

    /** GET /batches?search=&filter[course_id|status|instructor_id|date_from|date_to]=&sort=&per_page= */
    public function index(BatchIndexRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Batch::class);

        return $this->paginated(BatchResource::collection($this->batches->paginate($request->search(), $this->perPage())));
    }

    /**
     * GET /batches/options?search=&course_id=&for_attendance=1 (max 50).
     * Without for_attendance: open batches with seats left. With it: running and
     * completed batches — only those the user teaches unless they hold batches.edit.
     */
    public function options(BatchOptionsRequest $request): JsonResponse
    {
        $this->authorize('options', Batch::class);

        /** @var User $user */
        $user = $request->user();

        $scoped = $request->forAttendance()
            ? ! $user->can('accessAll', Batch::class)
            : ! $user->can('browseOptions', Batch::class);
        $instructorId = $scoped ? (int) ($user->employee?->getKey() ?? 0) : null;

        $options = $this->batches->options($request->search(), $request->courseId(), $request->forAttendance(), $instructorId);

        return $this->success($options->toBase()->map(fn (Batch $batch) => new BatchOptionResource($batch)));
    }

    /** POST /batches */
    public function store(BatchStoreRequest $request): JsonResponse
    {
        $this->authorize('create', Batch::class);

        $batch = $this->batches->create($request->batchData());

        return $this->created(new BatchResource($batch), 'Batch created successfully.');
    }

    /** GET /batches/{batch} */
    public function show(Batch $batch): JsonResponse
    {
        $this->authorize('view', $batch);

        return $this->success(new BatchResource($this->batches->loadDetails($batch)));
    }

    /** PUT|PATCH /batches/{batch} */
    public function update(BatchUpdateRequest $request, Batch $batch): JsonResponse
    {
        $this->authorize('update', $batch);

        $batch = $this->batches->update($batch, $request->batchData());

        return $this->success(new BatchResource($batch), 'Batch updated successfully.');
    }

    /** POST /batches/{batch}/status {status} */
    public function changeStatus(BatchStatusRequest $request, Batch $batch): JsonResponse
    {
        $this->authorize('changeStatus', $batch);

        $batch = $this->batches->changeStatus($batch, $request->status());

        return $this->success(new BatchResource($batch), "Batch marked as {$batch->status->label()}.");
    }

    /** DELETE /batches/{batch} — 409 when it has enrollments or attendance. */
    public function destroy(Batch $batch): JsonResponse
    {
        $this->authorize('delete', $batch);

        $this->batches->delete($batch);

        return $this->message('Batch deleted.');
    }
}
