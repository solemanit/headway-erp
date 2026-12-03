<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Academic\IndexPromotionsRequest;
use App\Http\Requests\Api\V1\Academic\StorePromotionRequest;
use App\Http\Requests\Api\V1\Academic\UpdatePromotionRequest;
use App\Http\Requests\Api\V1\Academic\ValidatePromotionRequest;
use App\Http\Resources\V1\Academic\PromotionResource;
use App\Models\Course;
use App\Models\Promotion;
use App\Services\Academic\PromotionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class PromotionController extends ApiController
{
    public function __construct(private readonly PromotionService $promotions) {}

    /** GET /promotions?search=&filter[is_active|course_id|valid_on]=&sort=&per_page= */
    public function index(IndexPromotionsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Promotion::class);

        $promotions = $this->promotions->paginate($request, $request->search(), $this->perPage());

        return $this->paginated(PromotionResource::collection($promotions));
    }

    /**
     * GET /promotions/validate?code=&course_id=[&date=] (promotions.view or enrollments.create)
     * → {valid, reason, reason_code, promotion, regular_fee, discount_amount, final_fee}
     */
    public function validateCode(ValidatePromotionRequest $request): JsonResponse
    {
        $this->authorize('validateCode', Promotion::class);

        $course = Course::query()->findOrFail($request->integer('course_id'));
        $date = $request->filled('date') ? CarbonImmutable::parse($request->string('date')->toString()) : null;

        $result = $this->promotions->check($request->string('code')->toString(), $course, $date);
        $promotion = $result['promotion'];
        $result['promotion'] = $promotion === null ? null : (new PromotionResource($promotion))->resolve($request);

        return $this->success($result, $result['valid'] ? 'The promotion code is valid.' : $result['reason']);
    }

    /** POST /promotions */
    public function store(StorePromotionRequest $request): JsonResponse
    {
        $this->authorize('create', Promotion::class);

        $promotion = $this->promotions->create($request->promotionData());

        return $this->created(new PromotionResource($promotion), 'Promotion created successfully.');
    }

    /** GET /promotions/{promotion} */
    public function show(Promotion $promotion): JsonResponse
    {
        $this->authorize('view', $promotion);

        return $this->success(new PromotionResource($promotion->load('course:id,code,name,regular_fee,is_discount_eligible')));
    }

    /** PUT /promotions/{promotion} */
    public function update(UpdatePromotionRequest $request, Promotion $promotion): JsonResponse
    {
        $this->authorize('update', $promotion);

        $promotion = $this->promotions->update($promotion, $request->promotionData());

        return $this->success(new PromotionResource($promotion), 'Promotion updated successfully.');
    }

    /** DELETE /promotions/{promotion} — soft delete; 409 once the promotion has been used (deactivate it instead). */
    public function destroy(Promotion $promotion): JsonResponse
    {
        $this->authorize('delete', $promotion);

        $this->promotions->delete($promotion);

        return $this->message('Promotion deleted.');
    }
}
