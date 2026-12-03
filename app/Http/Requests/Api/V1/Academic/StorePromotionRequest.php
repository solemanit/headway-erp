<?php

namespace App\Http\Requests\Api\V1\Academic;

/**
 * POST /api/v1/promotions — {code, name, description?, discount_type: fixed|percentage,
 * discount_value, course_id?, starts_at?, ends_at?, max_uses?, is_active?}
 */
class StorePromotionRequest extends PromotionRequest {}
