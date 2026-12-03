<?php

namespace App\Http\Resources\V1\Admin;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $type = self::subjectType($this->auditable_type);

        return [
            'id' => $this->id,
            'event' => $this->event,
            'event_label' => self::eventLabel($this->event),
            'auditable_type' => $type,
            'auditable_id' => $this->auditable_id,
            'subject' => self::subjectLabel($this->auditable_type, $this->auditable_id),
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'meta' => $this->meta,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'url' => $this->url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** "invoice.cancelled" => "Invoice Cancelled", "updated" => "Updated". */
    public static function eventLabel(string $event): string
    {
        return Str::headline(str_replace('.', ' ', $event));
    }

    /** Short model name of a stored morph type, e.g. "App\Models\Invoice" => "Invoice". */
    public static function subjectType(?string $morphType): ?string
    {
        if ($morphType === null || $morphType === '') {
            return null;
        }

        return class_basename(Relation::getMorphedModel($morphType) ?? $morphType);
    }

    /** "Invoice #12", or null for events without a subject. */
    public static function subjectLabel(?string $morphType, int|string|null $id): ?string
    {
        $type = self::subjectType($morphType);
        if ($type === null) {
            return null;
        }

        return $id !== null ? Str::headline($type).' #'.$id : Str::headline($type);
    }
}
