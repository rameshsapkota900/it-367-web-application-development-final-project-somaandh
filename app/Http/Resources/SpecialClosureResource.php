<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A holiday or closure with its reason and from–to window.
 */
class SpecialClosureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'closure_name' => $this->closure_name,
            'reason' => $this->reason,
            'type' => $this->type,
            'start_day' => $this->start_day,
            'start_time' => (string) $this->start_time,
            'end_day' => $this->end_day,
            'end_time' => (string) $this->end_time,
            'is_recurring' => (bool) $this->is_recurring,
            'label' => $this->windowLabel(now()),
            'created_by' => $this->created_by,
            'creator' => UserResource::make($this->whenLoaded('creator')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
