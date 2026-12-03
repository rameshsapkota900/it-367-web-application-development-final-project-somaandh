<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSpecialClosureRequest;
use App\Http\Requests\UpdateOperatingHourRequest;
use App\Http\Requests\UpdateSpecialClosureRequest;
use App\Http\Resources\BookingSlotResource;
use App\Http\Resources\SpecialClosureResource;
use App\Models\Booking;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Services\AnnouncementService;
use App\Services\ClosureService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Weekly opening hours (incl. the Sabbath), holidays/closures and the
 * public "is the laundry open?" status.
 */
class FacilityScheduleController extends Controller
{
    public function __construct(
        protected ClosureService $closures,
        protected ScheduleService $schedule,
        protected AnnouncementService $announcements,
    ) {}

    /**
     * Display all weekly operating hours, Monday → Sunday (public).
     */
    public function operatingHours(): JsonResponse
    {
        $hours = OperatingHour::query()
            // LOWER() so the order holds whether days are stored as "monday" (seeder) or "Monday"
            ->orderByRaw("CASE LOWER(day_of_week)
                WHEN 'monday' THEN 1
                WHEN 'tuesday' THEN 2
                WHEN 'wednesday' THEN 3
                WHEN 'thursday' THEN 4
                WHEN 'friday' THEN 5
                WHEN 'saturday' THEN 6
                WHEN 'sunday' THEN 7
                ELSE 8 END")
            ->get();

        return response()->json([
            'data' => $hours,
        ]);
    }

    /**
     * Update operating hours for a specific day (Staff/Admin). Upcoming bookings
     * that no longer fit are cancelled by the system (no strike, student notified).
     */
    public function updateOperatingHour(UpdateOperatingHourRequest $request, OperatingHour $operatingHour): JsonResponse
    {
        $cancelled = DB::transaction(function () use ($request, $operatingHour) {
            $operatingHour->update($request->validated());

            return $this->closures->applyHoursChange($operatingHour);
        });

        $this->announcements->hoursChanged($operatingHour->fresh());

        return response()->json([
            'data' => $operatingHour,
            'meta' => ['cancelled_bookings' => $cancelled],
        ]);
    }

    /**
     * List special closures and holidays (public). ?upcoming=1 hides past ones
     * (yearly recurring closures are always listed).
     */
    public function specialClosures(Request $request): AnonymousResourceCollection
    {
        $closures = SpecialClosure::query()
            ->when($request->boolean('upcoming'), function ($query) {
                $query->where(fn ($q) => $q->where('end_day', '>=', now()->toDateString())->orWhere('is_recurring', true));
            })
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            // The upcoming list (the landing page) runs by date; the full list shows the latest added first
            ->when(
                $request->boolean('upcoming'),
                fn ($q) => $q->orderBy('start_day', 'asc'),
                fn ($q) => $q->latest()->orderByDesc('id'),
            )
            ->get();

        return SpecialClosureResource::collection($closures);
    }

    /**
     * Add a holiday/closure (Staff/Admin). Upcoming bookings inside it are
     * cancelled by the system and the students are notified with the reason.
     */
    public function storeSpecialClosure(StoreSpecialClosureRequest $request): JsonResponse
    {
        $result = $this->closures->create($request->validated(), $request->user());

        return SpecialClosureResource::make($result['closure'])
            ->additional(['meta' => ['cancelled_bookings' => $result['cancelled_bookings']]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Edit a holiday/closure (Staff/Admin).
     */
    public function updateSpecialClosure(UpdateSpecialClosureRequest $request, SpecialClosure $specialClosure): JsonResponse
    {
        $result = $this->closures->update($specialClosure, $request->validated());

        return SpecialClosureResource::make($result['closure'])
            ->additional(['meta' => ['cancelled_bookings' => $result['cancelled_bookings']]])
            ->response();
    }

    /**
     * Preview before saving: which bookings a proposed closure would cancel.
     */
    public function previewSpecialClosure(StoreSpecialClosureRequest $request): JsonResponse
    {
        $proposed = new SpecialClosure($request->validated());

        return $this->affectedResponse($proposed);
    }

    /**
     * Bookings an existing closure affects (e.g. after editing it).
     */
    public function affectedBookings(SpecialClosure $specialClosure): JsonResponse
    {
        Gate::authorize('update', $specialClosure);

        return $this->affectedResponse($specialClosure);
    }

    /**
     * Delete a special closure (Staff/Admin). Cancelled bookings are not restored;
     * the slots simply become bookable again.
     */
    public function destroySpecialClosure(SpecialClosure $specialClosure): Response
    {
        Gate::authorize('delete', $specialClosure);

        $this->closures->delete($specialClosure);

        return response()->noContent();
    }

    /**
     * Public facility status: open now?, hours for the date, the closure in
     * force (title, reason, from–to) and upcoming closures.
     */
    public function facilityStatus(Request $request): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);

        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : now();

        return response()->json(['data' => $this->schedule->facilityStatus($date)]);
    }

    protected function affectedResponse(SpecialClosure $closure): JsonResponse
    {
        $bookings = $this->closures->affectedBookings($closure);

        return response()->json([
            'data' => [
                'count' => $bookings->count(),
                'bookings' => BookingSlotResource::collection($bookings)->resolve(),
                'students' => $bookings->map(fn (Booking $b) => ['id' => $b->student_id, 'name' => $b->student?->name])->unique('id')->values(),
            ],
        ]);
    }
}
