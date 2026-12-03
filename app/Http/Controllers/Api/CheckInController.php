<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\CheckInService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Check-in: QR code on the machine (student) with staff "Mark arrived" as the
 * fallback, plus staff corrections for check-ins and no-shows.
 */
class CheckInController extends Controller
{
    public function __construct(protected CheckInService $checkIns) {}

    /**
     * POST /api/check-in — the student scanned the QR code on a machine.
     */
    public function qr(CheckInRequest $request): BookingResource
    {
        $booking = $this->checkIns->qrCheckIn(
            $request->user(),
            $request->validated('machine_number'),
            $request->validated('token'),
        );

        return new BookingResource($booking->load(['machine', 'student']));
    }

    /**
     * POST /api/bookings/{booking}/mark-arrived — staff fallback check-in.
     */
    public function markArrived(Request $request, Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        return new BookingResource($this->checkIns->markArrived($booking, $request->user())->load(['machine', 'student']));
    }

    /**
     * POST /api/bookings/{booking}/undo-check-in — staff correction.
     */
    public function undoCheckIn(Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        return new BookingResource($this->checkIns->undoCheckIn($booking)->load(['machine', 'student']));
    }

    /**
     * PATCH /api/bookings/{booking}/no-show — staff marks a no-show (gives a strike).
     */
    public function markNoShow(Request $request, Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        return new BookingResource($this->checkIns->markNoShow($booking, $request->user())->load(['machine', 'student']));
    }

    /**
     * PATCH /api/bookings/{booking}/undo-no-show — the student did come; the strike is waived.
     */
    public function undoNoShow(Request $request, Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        return new BookingResource($this->checkIns->undoNoShow($booking, $request->user())->load(['machine', 'student']));
    }
}
