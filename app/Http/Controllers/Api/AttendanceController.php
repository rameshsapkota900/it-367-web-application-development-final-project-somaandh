<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function __construct(protected AttendanceService $attendance) {}

    /**
     * Display a listing of attendance shifts.
     * Staff see only their own shifts; Admins see all shifts.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        if ($user->isStudent()) {
            abort(403, 'Students are not authorized to view staff attendance records.');
        }

        // Shifts past closing time are closed before anything is listed, so the list is never stale
        $this->attendance->closeOverdueShifts();

        $this->validateListQuery($request, [
            'staff_id' => ['sometimes', 'nullable', 'integer'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $query = AttendanceRecord::query()->with('staff');

        // Attendance belongs to staff: an admin sees the staff members' shifts, never shifts of their own
        $query->whereIn('staff_id', User::withTrashed()->where('role', 'staff')->select('id'));

        if ($user->isStaff()) {
            $query->where('staff_id', $user->id);
        } elseif ($request->filled('staff_id')) {
            $query->where('staff_id', $request->integer('staff_id'));
        }

        if ($request->boolean('open')) {
            $query->whereNull('clock_out');
        }

        if ($request->filled('date_from')) {
            $query->whereDate('clock_in', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('clock_in', '<=', $request->input('date_to'));
        }

        $shifts = $query->orderBy('clock_in', 'desc')
            ->paginate($request->integer('per_page', 15));

        return AttendanceResource::collection($shifts);
    }

    /**
     * Only staff clock in and out. Students have no shifts, and an admin supervises the
     * staff's attendance (list and reports) without keeping a shift of their own.
     */
    protected function ensureStaff(User $user, string $action): void
    {
        abort_unless($user->isStaff(), 403, $user->isAdmin()
            ? "Attendance is for staff only: administrators do not {$action}."
            : "Students cannot {$action}: attendance is for staff only.");
    }

    /**
     * Get current active shift for the authenticated staff member.
     */
    public function currentShift(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->ensureStaff($user, 'have shifts');

        $this->attendance->closeOverdueShifts();

        $activeShift = AttendanceRecord::query()
            ->where('staff_id', $user->id)
            ->whereNull('clock_out')
            ->latest('clock_in')
            ->first();

        $resource = $activeShift ? new AttendanceResource($activeShift->load('staff')) : null;

        return response()->json([
            'has_active_shift' => $activeShift !== null,
            'shift' => $resource,
            'data' => $resource,
        ]);
    }

    /**
     * Clock in to start a new shift.
     */
    public function clockIn(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->ensureStaff($user, 'clock in');

        // A shift left open after closing time (yesterday's, say) must not block today's clock-in
        $this->attendance->closeOverdueShifts();

        // Shifts only run while the laundry is open (08:00-22:00 by default)
        if ($problem = $this->attendance->clockInProblem(now())) {
            throw ValidationException::withMessages(['attendance' => [$problem]]);
        }

        // Check if there is already an open shift
        $hasOpenShift = AttendanceRecord::query()
            ->where('staff_id', $user->id)
            ->whereNull('clock_out')
            ->exists();

        if ($hasOpenShift) {
            throw ValidationException::withMessages([
                'attendance' => ['You are already clocked in to an active shift. Please clock out first.'],
            ]);
        }

        $shift = AttendanceRecord::create([
            'staff_id' => $user->id,
            'clock_in' => now(),
            'clock_out' => null,
            'duration_seconds' => null,
        ]);

        $shift->load('staff');

        return (new AttendanceResource($shift))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Clock out to conclude the active shift.
     */
    public function clockOut(Request $request): AttendanceResource
    {
        $user = $request->user();

        $this->ensureStaff($user, 'clock out');

        $shift = AttendanceRecord::query()
            ->where('staff_id', $user->id)
            ->whereNull('clock_out')
            ->latest('clock_in')
            ->first();

        if (! $shift) {
            throw ValidationException::withMessages([
                'attendance' => ['No active clocked-in shift found to clock out from.'],
            ]);
        }

        // Clocking out late (after closing) still ends the shift at closing time
        $clockOutTime = $this->attendance->clockOutTime($shift, now());
        $durationSeconds = $shift->elapsedSecondsUntil($clockOutTime);

        $shift->update([
            'clock_out' => $clockOutTime,
            'duration_seconds' => $durationSeconds,
        ]);

        $shift->load('staff');

        return new AttendanceResource($shift);
    }
}
