<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Admin management of staff accounts (all routes are behind role:admin).
 */
class StaffController extends Controller
{
    use ManagesAccounts;

    protected function role(): string
    {
        return 'staff';
    }

    /**
     * POST /api/admin/staff — leave the password empty to get a temporary one
     * (shown once). The staff member must change it at first sign-in.
     */
    public function store(StoreStaffRequest $request, AccountService $accounts): JsonResponse
    {
        $result = $accounts->createStaff($request->validated());

        return UserResource::make($result['user'])
            ->additional(['meta' => [
                'temporary_password' => $result['temporary_password'],
                'must_change_password' => true,
            ]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /api/admin/staff/{user} — profile, assigned machines, recent shifts, hours this month.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $this->ensureRole($user);
        Gate::authorize('view', $user);

        $user->load(['attendanceRecords' => fn ($q) => $q->latest('clock_in')->limit(10)]);

        app(AttendanceService::class)->closeOverdueShifts();

        $month = now()->startOfMonth();
        $durationSecondsThisMonth = $user->attendanceRecords()
            ->whereBetween('clock_in', [$month, $month->copy()->endOfMonth()])
            ->sum('duration_seconds');

        return response()->json([
            'data' => (new UserResource($user))->resolve($request) + [
                'recent_shifts' => AttendanceResource::collection($user->attendanceRecords)->resolve($request),
                'duration_seconds_this_month' => (int) $durationSecondsThisMonth,
                'hours_this_month' => round((float) $durationSecondsThisMonth / 3600, 2),
                'is_clocked_in' => $user->attendanceRecords()->whereNull('clock_out')->exists(),
            ],
        ]);
    }
}
