<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Controls the JSON structure for Machine API responses.
 * Never leaks internal details and supports eager loaded relationships without N+1 queries.
 */
class MachineResource extends JsonResource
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
            'machine_number' => $this->machine_number,
            'machine_type' => $this->machine_type,
            'capacity_kg' => (int) $this->capacity_kg,
            'price' => (float) $this->price,
            'cycle_minutes' => (int) $this->cycle_minutes,
            // QR check-in secret: admins only (they print the code on the machine)
            'qr_token' => $this->when($request->user()?->isAdmin() ?? false, $this->qr_token),
            'check_in_url' => $this->when(
                $request->user()?->isAdmin() ?? false,
                fn () => '/check-in?machine='.urlencode($this->machine_number).'&token='.$this->qr_token,
            ),
            'status' => $this->status,
            'is_available' => $this->isAvailable(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
