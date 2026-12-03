<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\IndexLoginActivitiesRequest;
use App\Http\Resources\V1\Admin\LoginActivityResource;
use App\Models\LoginActivity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class LoginActivityController extends ApiController
{
    /**
     * GET /login-activities — sign-in history (permission audit_logs.view).
     * ?search= matches email or IP; filter[user_id|status|email|date_from|date_to]; sort=-created_at.
     */
    public function index(IndexLoginActivitiesRequest $request): JsonResponse
    {
        $this->authorize('audit_logs.view');

        $search = trim((string) $request->validated('search'));

        $activities = QueryBuilder::for(LoginActivity::query()->with('user:id,name,email,deleted_at'))
            ->allowedFilters(
                AllowedFilter::exact('user_id'),
                AllowedFilter::exact('status'),
                AllowedFilter::partial('email'),
                AllowedFilter::callback('date_from', fn (Builder $query, mixed $value) => $query->where(
                    'created_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', (string) $value)->startOfDay(),
                )),
                AllowedFilter::callback('date_to', fn (Builder $query, mixed $value) => $query->where(
                    'created_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', (string) $value)->endOfDay(),
                )),
            )
            ->allowedSorts('created_at', 'email', 'status')
            ->defaultSort('-created_at', '-id')
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('email', 'like', '%'.$search.'%')->orWhere('ip_address', 'like', '%'.$search.'%'),
            ))
            ->paginate($this->perPage())
            ->withQueryString();

        return $this->paginated(LoginActivityResource::collection($activities));
    }
}
