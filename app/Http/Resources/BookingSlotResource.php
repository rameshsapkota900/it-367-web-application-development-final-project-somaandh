<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A booking as a time slot only: shows when a machine is taken without
 * revealing which student booked it. Used for students on the machine schedule.
 */
class BookingSlotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'machine_id' => $this->machine_id,
            'booking_date' => $this->booking_date?->format('Y-m-d'),
            'start_time' => (string) $this->start_time,
            'end_time' => (string) $this->end_time,
            'status' => $this->status,
            'is_mine' => $this->student_id === $request->user()?->id,
        ];
    }
}
