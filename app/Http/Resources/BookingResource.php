<?php

namespace App\Http\Resources;

use App\Services\CheckInService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Controls the JSON serialization for Booking API responses.
 * Eager-loads student and machine relationships without N+1 queries.
 */
class BookingResource extends JsonResource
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
            'student_id' => $this->student_id,
            'machine_id' => $this->machine_id,
            'booking_date' => $this->booking_date?->format('Y-m-d'),
            'start_time' => (string) $this->start_time,
            'end_time' => (string) $this->end_time,
            'status' => $this->status,
            'cancellation_reason' => $this->cancellation_reason,
            'can_be_cancelled' => $this->canBeCancelled(),
            'is_walk_in' => (bool) $this->is_walk_in,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'check_in_method' => $this->check_in_method,
            'no_show_at' => $this->no_show_at?->toIso8601String(),
            // The QR check-in window (10 min before to 10 min after the start by default) and where we are in it
            ...$this->checkInWindow(),
            'student' => UserResource::make($this->whenLoaded('student')),
            'machine' => MachineResource::make($this->whenLoaded('machine')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * check_in_state: "upcoming" (not open yet), "open" (scan now), "closed" (missed;
     * the QR code no longer works for this booking) or null when check-in does not apply.
     *
     * @return array{check_in_opens_at: ?string, check_in_closes_at: ?string, check_in_state: ?string}
     */
    protected function checkInWindow(): array
    {
        if ($this->status !== 'confirmed' || $this->booking_date === null) {
            return ['check_in_opens_at' => null, 'check_in_closes_at' => null, 'check_in_state' => null];
        }

        [$opens, $closes] = app(CheckInService::class)->window($this->resource);
        $now = now();

        return [
            'check_in_opens_at' => $opens->toIso8601String(),
            'check_in_closes_at' => $closes->toIso8601String(),
            'check_in_state' => match (true) {
                $now->lt($opens) => 'upcoming',
                $now->gt($closes) => 'closed',
                default => 'open',
            },
        ];
    }
}
