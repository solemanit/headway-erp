<?php

namespace App\Http\Resources\V1\Admin;

use App\Models\LoginActivity;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\UserAgentParser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property LoginActivity $resource
 */
class LoginActivityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $activity = $this->resource;
        $agent = app(UserAgentParser::class)->parse($activity->user_agent);

        return [
            'id' => $activity->id,
            'user_id' => $activity->user_id,
            'user' => $this->whenLoaded('user', fn () => $activity->user === null ? null : [
                'id' => $activity->user->id,
                'name' => $activity->user->name,
                'email' => $activity->user->email,
            ]),
            'email' => $activity->email,
            'status' => $activity->status->value,
            'status_label' => $activity->status->label(),
            'reason' => $activity->reason,
            'reason_label' => LoginActivityRecorder::reasonLabel($activity->reason),
            'ip_address' => $activity->ip_address,
            'user_agent' => $activity->user_agent,
            'browser' => $agent['browser'],
            'platform' => $agent['platform'],
            'device' => $agent['device'],
            'created_at' => $activity->created_at?->toIso8601String(),
        ];
    }
}
