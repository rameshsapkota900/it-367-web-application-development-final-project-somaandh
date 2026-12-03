<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\BookingSlotResource;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Services\BookingService;
use App\Support\AnalyticsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __construct(
        protected BookingService $bookingService
    ) {}

    /**
     * Display a listing of bookings with role-based scoping, filtering, sorting, and pagination.
     *
     * Combinable query parameters:
     * - ?sort=-created_at (default: the latest booking first), booking_date, start_time, status; a leading - means descending
     * - ?status=confirmed|in_progress|completed|cancelled
     * - ?machine_id=1
     * - ?student_id=2 (staff/admin only)
     * - ?booking_date=2026-11-24
     * - ?search=WM-01 (machine number, student name or email; case-insensitive)
     * - ?sort=-booking_date|start_time|created_at
     * - ?per_page=15
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Booking::class);

        $this->validateListQuery($request, [
            'machine_id' => ['sometimes', 'nullable', 'integer'],
            'student_id' => ['sometimes', 'nullable', 'integer'],
            'booking_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $user = $request->user();
        $query = Booking::query()->with(['student', 'machine']);

        // Role-based scoping: Students only see their own bookings; Staff/Admins see all
        if ($user->isStudent()) {
            $query->where('student_id', $user->id);
        } elseif ($request->filled('student_id')) {
            $query->where('student_id', $request->integer('student_id'));
        }

        // Filter by machine
        if ($request->filled('machine_id')) {
            $query->where('machine_id', $request->integer('machine_id'));
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter by booking date
        if ($request->filled('booking_date')) {
            $query->whereDate('booking_date', $request->input('booking_date'));
        }

        // Search by machine number, or (staff/admin) by student name or email
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';

            $query->where(function ($q) use ($term, $user) {
                $q->whereHas('machine', fn ($m) => $m->whereLike('machine_number', $term));

                if ($user->isStaffOrAdmin()) {
                    $q->orWhereHas('student', fn ($s) => $s->whereLike('name', $term)->orWhereLike('email', $term));
                }
            });
        }

        // Sorting whitelist
        $sort = $request->input('sort', '-created_at');
        $direction = 'asc';
        if (str_starts_with($sort, '-')) {
            $direction = 'desc';
            $sort = substr($sort, 1);
        }

        $allowedSorts = ['booking_date', 'start_time', 'created_at', 'status'];
        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        // The latest booking comes first; the id keeps bookings made in the same second in a fixed order
        $query->orderBy('id', $direction === 'asc' && in_array($sort, $allowedSorts, true) ? 'asc' : 'desc');

        $bookings = $query->paginate($request->integer('per_page', 15));

        return BookingResource::collection($bookings);
    }

    /**
     * Store a newly created booking enforcing Business Rules 1 & 2 via BookingService.
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        Gate::authorize('create', Booking::class);

        $currentUser = $request->user();
        $student = $currentUser;

        // If staff or admin books on behalf of a specific student
        if ($currentUser->isStaffOrAdmin() && $request->filled('student_id')) {
            $student = User::findOrFail($request->integer('student_id'));
        }

        $booking = $this->bookingService->createBooking($student, $request->validated());
        $booking->load(['student', 'machine']);

        return (new BookingResource($booking))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Display the specified booking.
     */
    public function show(Booking $booking): BookingResource
    {
        Gate::authorize('view', $booking);

        $booking->load(['student', 'machine']);

        return new BookingResource($booking);
    }

    /**
     * Update the specified booking in storage (Staff/Admin).
     */
    public function update(Request $request, Booking $booking): BookingResource
    {
        Gate::authorize('update', $booking);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:confirmed,in_progress,completed,cancelled'],
        ]);

        $status = $validated['status'] ?? null;

        if ($status === 'cancelled' && $booking->isActive()) {
            // Same path as a student cancel (frees the slot, tells the waitlist); staff skip the cut-off
            $this->bookingService->cancelBooking($booking, 'Cancelled by staff', $request->user(), enforceCutoff: false);
        } elseif ($status !== null && in_array($status, Booking::ACTIVE_STATUSES, true) && ! $booking->isActive()) {
            // Putting a cancelled booking back is a new claim on the slot: all booking rules apply
            $this->bookingService->reactivateBooking($booking, $status);
        } elseif ($status !== null) {
            $booking->update(['status' => $status]);
            AnalyticsCache::forget();
        }

        $booking->refresh()->load(['student', 'machine']);

        return new BookingResource($booking);
    }

    /**
     * Cancel an active booking enforcing the 30-minute advance cutoff (Business Rule 2B).
     */
    public function cancel(CancelBookingRequest $request, Booking $booking): BookingResource
    {
        Gate::authorize('cancel', $booking);

        $reason = $request->validated('cancellation_reason');
        $cancelled = $this->bookingService->cancelBooking($booking, $reason, $request->user());
        $cancelled->load(['student', 'machine']);

        return new BookingResource($cancelled);
    }

    /**
     * Remove the specified booking from storage (Admin only).
     */
    public function destroy(Booking $booking): Response
    {
        Gate::authorize('delete', $booking);

        $booking->delete();
        AnalyticsCache::forget();

        return response()->noContent();
    }

    /**
     * Display the booking schedule for a specific machine.
     *
     * Any authenticated user can see when the machine is taken. Staff and admins
     * also see who booked each slot; students only see time slots (no identities).
     */
    public function machineSchedule(Request $request, Machine $machine): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Booking::class);

        $this->validateListQuery($request, [
            'booking_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $canSeeStudents = $request->user()->isStaffOrAdmin();

        $query = Booking::query()
            ->where('machine_id', $machine->id)
            ->when($canSeeStudents, fn ($q) => $q->with(['student', 'machine']));

        if ($request->filled('booking_date')) {
            $query->whereDate('booking_date', $request->input('booking_date'));
        } else {
            $query->whereDate('booking_date', '>=', now()->toDateString());
        }

        $bookings = $query->orderBy('booking_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->paginate($request->integer('per_page', 20));

        return $canSeeStudents
            ? BookingResource::collection($bookings)
            : BookingSlotResource::collection($bookings);
    }
}
