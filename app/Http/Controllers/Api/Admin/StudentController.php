<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BanStudentRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\StrikeResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\StrikeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin management of student accounts: standing, strikes and manual bans
 * (all routes are behind role:admin).
 */
class StudentController extends Controller
{
    use ManagesAccounts;

    public function __construct(protected StrikeService $strikes) {}

    protected function role(): string
    {
        return 'student';
    }

    /**
     * ?standing=banned|warned|good
     *
     * @param  Builder<User>  $query
     */
    protected function applyFilters(Request $request, $query): void
    {
        match ($request->input('standing')) {
            'banned' => $query->where('banned_until', '>', now()),
            'warned' => $query->whereHas('strikes', fn ($q) => $q->counting()),
            'good' => $query->whereDoesntHave('strikes', fn ($q) => $q->counting())
                ->where(fn ($q) => $q->whereNull('banned_until')->orWhere('banned_until', '<=', now())),
            default => null,
        };
    }

    /**
     * GET /api/admin/students/{user} — profile, standing, recent bookings and strikes.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $this->ensureRole($user);
        Gate::authorize('view', $user);

        $bookings = $user->bookings()->with('machine')->latest()->orderByDesc('id')->limit(10)->get();
        $strikes = $user->strikes()->with('appeal')->latest()->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'data' => (new UserResource($user))->resolve($request) + [
                'standing' => $this->strikes->standing($user),
                'recent_bookings' => BookingResource::collection($bookings)->resolve($request),
                'strikes' => StrikeResource::collection($strikes)->resolve($request),
                'no_show_count' => $user->bookings()->where('status', 'no_show')->count(),
            ],
        ]);
    }

    /**
     * POST /api/admin/students/{user}/ban — manual ban; future bookings are cancelled.
     */
    public function ban(BanStudentRequest $request, User $user): UserResource
    {
        $this->ensureRole($user);

        $this->strikes->ban($user, (int) $request->validated('days'), $request->validated('reason'));

        return new UserResource($user->fresh());
    }

    /**
     * POST /api/admin/students/{user}/unban
     */
    public function unban(User $user): UserResource
    {
        $this->ensureRole($user);
        Gate::authorize('discipline', $user);

        $this->strikes->unban($user);

        return new UserResource($user->fresh());
    }
}
