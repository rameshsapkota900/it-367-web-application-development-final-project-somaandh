<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RunDueJobs;
use App\Http\Requests\StoreWaitlistRequest;
use App\Http\Requests\StoreWalkInRequest;
use App\Http\Requests\UpdateSettingsRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\WaitlistEntryResource;
use App\Models\Machine;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\BookingService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Day-to-day operations: walk-ins (staff), booking rules (admin) and the
 * student waitlist.
 */
class OperationsController extends Controller
{
    /**
     * POST /api/walk-ins — staff record a student using a free machine now.
     */
    public function storeWalkIn(StoreWalkInRequest $request, BookingService $bookings): JsonResponse
    {
        $booking = $bookings->createWalkIn(
            User::findOrFail($request->validated('student_id')),
            Machine::findOrFail($request->validated('machine_id')),
            $request->user(),
        );

        return (new BookingResource($booking->load(['machine', 'student'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /api/students/lookup?search= — staff find the student for a walk-in.
     * Returns at most 10 active students with only the fields needed to pick one.
     */
    public function lookupStudents(Request $request): JsonResponse
    {
        abort_unless($request->user()->isStaffOrAdmin(), 403, 'Only staff or administrators can look up students.');

        $validated = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']]);
        $term = '%'.$validated['search'].'%';

        $students = User::query()
            ->where('role', 'student')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereLike('name', $term)->orWhereLike('email', $term))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'email']);

        return response()->json(['data' => $students]);
    }

    /**
     * GET /api/admin/settings — every booking rule with its current value.
     */
    public function settings(Request $request, SettingsService $settings): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only administrators can view settings.');

        return response()->json(['data' => $settings->all()]);
    }

    /**
     * PUT /api/admin/settings — change one or more booking rules.
     */
    public function updateSettings(UpdateSettingsRequest $request, SettingsService $settings): JsonResponse
    {
        $saved = $settings->update($request->validated());

        // The new rules work from this moment: do not wait for the next job run
        RunDueJobs::runNow();

        return response()->json(['data' => $saved]);
    }

    /**
     * GET /api/waitlist — the student's own waitlist entries.
     */
    public function waitlist(Request $request): AnonymousResourceCollection
    {
        $entries = $request->user()->waitlistEntries()
            ->whereDate('booking_date', '>=', now()->toDateString())
            ->latest()
            ->orderByDesc('id')
            ->get();

        return WaitlistEntryResource::collection($entries);
    }

    /**
     * POST /api/waitlist — notify me when a washer/dryer slot frees up on a date.
     */
    public function joinWaitlist(StoreWaitlistRequest $request): JsonResponse
    {
        $entry = WaitlistEntry::firstOrCreate(
            [
                'user_id' => $request->user()->id,
                'machine_type' => $request->validated('machine_type'),
                'booking_date' => $request->validated('booking_date'),
            ],
            ['notified_at' => null],
        );

        return (new WaitlistEntryResource($entry))
            ->response()
            ->setStatusCode($entry->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * DELETE /api/waitlist/{waitlistEntry}
     */
    public function leaveWaitlist(Request $request, WaitlistEntry $waitlistEntry): Response
    {
        abort_unless($waitlistEntry->user_id === $request->user()->id, 403, 'This is not your waitlist entry.');

        $waitlistEntry->delete();

        return response()->noContent();
    }
}
