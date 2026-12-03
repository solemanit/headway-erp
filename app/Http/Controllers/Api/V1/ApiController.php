<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

/**
 * Base controller for every /api/v1 endpoint.
 *
 * Standard success envelope:
 *   { "success": true, "message": string|null, "data": mixed, "meta"?: {...} }
 * Paginated lists add "meta" = {current_page, per_page, total, last_page, from, to}.
 * Errors are rendered by the exception handler as
 *   { "success": false, "message": string, "errors"?: {field: [msg]}, "code"?: string }
 *
 * Controllers stay thin: validate (FormRequest) -> authorize (Policy) -> call a Service -> return a Resource.
 */
abstract class ApiController extends Controller
{
    use AuthorizesRequests;

    protected const int DEFAULT_PER_PAGE = 15;

    protected const int MAX_PER_PAGE = 100;

    /** @param  array<string, mixed>  $meta */
    protected function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $this->resolveData($data),
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    protected function created(mixed $data = null, ?string $message = 'Created successfully.'): JsonResponse
    {
        return $this->success($data, $message, 201);
    }

    protected function message(string $message, int $status = 200): JsonResponse
    {
        return $this->success(null, $message, $status);
    }

    /**
     * Return a paginated resource collection in the standard envelope.
     *
     * @param  array<string, mixed>  $extraMeta  e.g. ['summary' => [...totals...]]
     */
    protected function paginated(ResourceCollection $collection, ?string $message = null, array $extraMeta = []): JsonResponse
    {
        $paginator = $collection->resource;

        $meta = [];
        if ($paginator instanceof LengthAwarePaginator) {
            $meta = [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ];
        }

        return $this->success($collection->resolve(request()), $message, 200, array_merge($meta, $extraMeta));
    }

    /** Page size from ?per_page=, clamped to [1, MAX_PER_PAGE]. */
    protected function perPage(): int
    {
        $perPage = (int) request()->integer('per_page', self::DEFAULT_PER_PAGE);

        return max(1, min($perPage, self::MAX_PER_PAGE));
    }

    private function resolveData(mixed $data): mixed
    {
        if ($data instanceof JsonResource) {
            return $data->resolve(request());
        }

        if ($data instanceof Collection) {
            return $data->map(fn ($item) => $item instanceof JsonResource ? $item->resolve(request()) : $item)->all();
        }

        return $data;
    }
}
