<?php

namespace App\Http\Resources\V1\Admin;

use App\Notifications\BaseNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/** @mixin DatabaseNotification */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = is_array($this->data) ? $this->data : [];
        $level = $data['level'] ?? null;

        return [
            'id' => $this->id,
            'type' => Str::snake(class_basename((string) $this->type)),
            'title' => (string) ($data['title'] ?? Str::headline(class_basename((string) $this->type))),
            'message' => (string) ($data['message'] ?? ''),
            'url' => isset($data['url']) && is_string($data['url']) ? $data['url'] : null,
            'icon' => isset($data['icon']) && is_string($data['icon']) ? $data['icon'] : 'bell',
            'level' => in_array($level, BaseNotification::LEVELS, true) ? $level : BaseNotification::LEVEL_INFO,
            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
