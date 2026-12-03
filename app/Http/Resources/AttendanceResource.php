<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'clock_in' => $this->clock_in?->toIso8601String(),
            'clock_out' => $this->clock_out?->toIso8601String(),
            'duration_seconds' => $this->duration_seconds !== null ? (int) $this->duration_seconds : null,
            'total_hours' => $this->calculatedTotalHours(),
            'is_open' => $this->isOpen(),
            'auto_clocked_out' => (bool) $this->auto_clocked_out,
            'staff' => UserResource::make($this->whenLoaded('staff')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
