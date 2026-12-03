<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A no-show strike and whether it still counts.
 */
class StrikeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'booking_id' => $this->booking_id,
            'reason' => $this->reason,
            'state' => $this->state(),
            'counts' => $this->isCounting(),
            'issued_by' => $this->issued_by,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'waived_at' => $this->waived_at?->toIso8601String(),
            'waive_reason' => $this->waive_reason,
            // Only the owner, once, within 48 hours, and only while the strike has not been waived
            'can_appeal' => $this->when($this->relationLoaded('appeal'), fn () => $this->user_id === $request->user()?->id
                && $this->appeal === null
                && $this->waived_at === null
                && $this->created_at?->gt(now()->subHours(48))),
            'appeal' => StrikeAppealResource::make($this->whenLoaded('appeal')),
            'booking' => BookingResource::make($this->whenLoaded('booking')),
            'user' => UserResource::make($this->whenLoaded('user')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
