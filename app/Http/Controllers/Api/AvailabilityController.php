<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Machine;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What students and staff see before acting: free start times, the live
 * machine board and the staff "today" board.
 */
class AvailabilityController extends Controller
{
    public function __construct(protected ScheduleService $schedule) {}

    /**
     * GET /api/bookings/available-slots?machine_id=&date=
     * Valid start times only (15-minute steps; hours, Sabbath, closures, cycle and taken slots applied).
     */
    public function availableSlots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'machine_id' => ['required', 'integer', 'exists:machines,id'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $machine = Machine::findOrFail($validated['machine_id']);

        return response()->json(['data' => $this->schedule->availableSlots($machine, Carbon::parse($validated['date']))]);
    }

    /**
     * GET /api/machines/availability?date=&type=
     * One row per machine with a badge (available, reserved_soon, in_use, maintenance, closed, closed_holiday).
     */
    public function board(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'type' => ['sometimes', 'in:washer,dryer'],
        ]);

        $date = isset($validated['date']) ? Carbon::parse($validated['date']) : now();

        return response()->json([
            'data' => $this->schedule->machineBoard($date, $validated['type'] ?? null),
            'meta' => ['facility' => $this->schedule->facilityStatus($date)],
        ]);
    }

    /**
     * GET /api/staff/today — staff/admin board of today's bookings, grouped by machine.
     */
    public function today(Request $request): JsonResponse
    {
        abort_unless($request->user()->isStaffOrAdmin(), 403, 'Only staff or administrators can view the daily board.');

        $bookings = Booking::query()
            ->whereDate('booking_date', now()->toDateString())
            ->with(['student', 'machine'])
            ->orderBy('start_time')
            ->get();

        $groups = $bookings->groupBy('machine_id')->map(fn ($items) => [
            'machine' => [
                'id' => $items->first()->machine->id,
                'machine_number' => $items->first()->machine->machine_number,
                'machine_type' => $items->first()->machine->machine_type,
                'status' => $items->first()->machine->status,
            ],
            'bookings' => BookingResource::collection($items)->resolve($request),
        ])->values();

        return response()->json([
            'data' => $groups,
            'meta' => [
                'date' => now()->toDateString(),
                'counts' => $bookings->countBy('status'),
            ],
        ]);
    }
}
