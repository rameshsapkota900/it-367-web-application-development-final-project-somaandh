<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student's appeal against a strike and the admin's decision.
 */
class StrikeAppealResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'strike_id' => $this->strike_id,
            'user_id' => $this->user_id,
            'message' => $this->message,
            'status' => $this->status,
            'review_note' => $this->review_note,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'user' => UserResource::make($this->whenLoaded('user')),
            'strike' => StrikeResource::make($this->whenLoaded('strike')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
