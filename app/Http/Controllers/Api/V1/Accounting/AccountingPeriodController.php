<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Accounting\GenerateAccountingPeriodsRequest;
use App\Http\Requests\Api\V1\Accounting\IndexAccountingPeriodsRequest;
use App\Http\Resources\V1\Accounting\AccountingPeriodResource;
use App\Models\AccountingPeriod;
use App\Services\Accounting\AccountingPeriodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Monthly accounting periods: list, generate a fiscal year, close and reopen. */
class AccountingPeriodController extends ApiController
{
    public function __construct(private readonly AccountingPeriodService $periods) {}

    /** GET /accounting-periods?filter[fiscal_year]=&filter[status]=&sort=&per_page= */
    public function index(IndexAccountingPeriodsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', AccountingPeriod::class);

        return $this->paginated(AccountingPeriodResource::collection($this->periods->paginate($this->perPage())));
    }

    /** POST /accounting-periods/generate {start_year} — idempotent. */
    public function generate(GenerateAccountingPeriodsRequest $request): JsonResponse
    {
        $this->authorize('generate', AccountingPeriod::class);

        $periods = $this->periods->generateFiscalYear($request->integer('start_year'));

        return $this->success(
            $periods->toBase()->map(fn (AccountingPeriod $period) => new AccountingPeriodResource($period)),
            'Accounting periods generated for fiscal year '.$this->periods->fiscalYearLabel($periods->first()->start_date).'.',
        );
    }

    /** POST /accounting-periods/{period}/close — 409 while draft vouchers exist in the period. */
    public function close(Request $request, AccountingPeriod $period): JsonResponse
    {
        $this->authorize('manage', $period);

        $period = $this->periods->close($period, $request->user());

        return $this->success(new AccountingPeriodResource($period), "Accounting period {$period->name} closed.");
    }

    /** POST /accounting-periods/{period}/reopen */
    public function reopen(AccountingPeriod $period): JsonResponse
    {
        $this->authorize('manage', $period);

        $period = $this->periods->reopen($period);

        return $this->success(new AccountingPeriodResource($period), "Accounting period {$period->name} reopened.");
    }
}
