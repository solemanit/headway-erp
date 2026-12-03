<?php

namespace App\Http\Resources\V1\Academic;

use App\Models\Promotion;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A promotion code. `status` summarises whether it can be used today:
 * inactive (switched off), scheduled (not started), expired, exhausted (usage
 * limit reached) or active.
 *
 * @property Promotion $resource
 */
class PromotionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $promotion = $this->resource;
        $actor = $request->user();
        $status = self::status($promotion);

        return [
            'id' => $promotion->id,
            'code' => $promotion->code,
            'name' => $promotion->name,
            'description' => $promotion->description,
            'discount_type' => $promotion->discount_type->value,
            'discount_type_label' => $promotion->discount_type->label(),
            'discount_value' => Money::of($promotion->discount_value),
            'course_id' => $promotion->course_id,
            'course' => $this->whenLoaded('course', fn () => $promotion->course === null ? null : [
                'id' => $promotion->course->id,
                'code' => $promotion->course->code,
                'name' => $promotion->course->name,
            ]),
            'applies_to_all_courses' => $promotion->course_id === null,
            'starts_at' => $promotion->starts_at?->toDateString(),
            'ends_at' => $promotion->ends_at?->toDateString(),
            'max_uses' => $promotion->max_uses,
            'used_count' => $promotion->used_count,
            'remaining_uses' => $promotion->max_uses === null ? null : max(0, $promotion->max_uses - $promotion->used_count),
            'is_active' => $promotion->is_active,
            'status' => $status,
            'status_label' => Str::headline($status),
            'created_at' => $promotion->created_at?->toIso8601String(),
            'updated_at' => $promotion->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, fn () => [
                'edit' => $actor->can('update', $promotion),
                'delete' => $promotion->used_count === 0 && $actor->can('delete', $promotion),
            ]),
        ];
    }

    /** inactive | scheduled | expired | exhausted | active (as of today). */
    public static function status(Promotion $promotion): string
    {
        $today = today()->toDateString();

        return match (true) {
            ! $promotion->is_active => 'inactive',
            $promotion->starts_at !== null && $promotion->starts_at->toDateString() > $today => 'scheduled',
            $promotion->ends_at !== null && $promotion->ends_at->toDateString() < $today => 'expired',
            ! $promotion->hasRemainingUses() => 'exhausted',
            default => 'active',
        };
    }
}
