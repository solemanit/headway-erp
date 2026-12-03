<?php

namespace App\Http\Requests\Api\V1\Academic;

/**
 * PUT /api/v1/promotions/{promotion} — same body as create; max_uses may not
 * drop below the number of times the promotion has already been used.
 */
class UpdatePromotionRequest extends PromotionRequest {}
