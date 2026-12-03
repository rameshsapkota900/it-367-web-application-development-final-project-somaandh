<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewAppealRequest;
use App\Http\Requests\StoreAppealRequest;
use App\Http\Requests\WaiveStrikeRequest;
use App\Http\Resources\StrikeAppealResource;
use App\Http\Resources\StrikeResource;
use App\Models\Strike;
use App\Models\StrikeAppeal;
use App\Models\User;
use App\Notifications\AppealReviewed;
use App\Notifications\AppealSubmitted;
use App\Services\StrikeService;
use App\Support\SafeNotify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * No-show strikes: a student's standing, staff waivers, and appeals.
 */
class StrikeController extends Controller
{
    public function __construct(protected StrikeService $strikes) {}

    /**
     * GET /api/me/standing — strikes, warning level, ban and booking limit for the signed-in student.
     */
    public function standing(Request $request): JsonResponse
    {
        $user = $request->user();

        $strikes = $user->strikes()->with(['appeal', 'booking.machine'])->latest()->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'data' => $this->strikes->standing($user) + [
                'strikes' => StrikeResource::collection($strikes)->resolve($request),
            ],
        ]);
    }

    /**
     * GET /api/strikes?user_id=&state= — staff/admin list of strikes.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->isStaffOrAdmin(), 403, 'Only staff or administrators can list strikes.');

        $this->validateListQuery($request, [
            'user_id' => ['sometimes', 'nullable', 'integer'],
            'state' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $strikes = Strike::query()
            ->with(['user', 'appeal'])
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->input('state') === 'active', fn ($q) => $q->counting())
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return StrikeResource::collection($strikes);
    }

    /**
     * PATCH /api/strikes/{strike}/waive — remove a strike with a reason (staff/admin).
     */
    public function waive(WaiveStrikeRequest $request, Strike $strike): StrikeResource
    {
        $strike = $this->strikes->waive($strike, $request->user(), $request->validated('reason'));

        return new StrikeResource($strike->load('appeal'));
    }

    /**
     * POST /api/strikes/{strike}/appeal — the student appeals once, within 48 hours.
     */
    public function appeal(StoreAppealRequest $request, Strike $strike): JsonResponse
    {
        if ($strike->appeal()->exists()) {
            throw ValidationException::withMessages(['strike' => ['You have already appealed this strike.']]);
        }

        if ($strike->waived_at !== null) {
            throw ValidationException::withMessages(['strike' => ['This strike has already been removed.']]);
        }

        if ($strike->created_at->lt(now()->subHours(48))) {
            throw ValidationException::withMessages(['strike' => ['Appeals must be made within 48 hours of the strike.']]);
        }

        $appeal = StrikeAppeal::create([
            'strike_id' => $strike->id,
            'user_id' => $request->user()->id,
            'message' => $request->validated('message'),
            'status' => 'pending',
        ]);

        Notification::send(User::query()->where('role', 'admin')->where('is_active', true)->get(), new AppealSubmitted($appeal));

        return (new StrikeAppealResource($appeal))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /api/appeals?status=pending — admin review queue.
     */
    public function appeals(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', StrikeAppeal::class);
        $this->validateListQuery($request);

        $appeals = StrikeAppeal::query()
            ->with(['user', 'strike'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return StrikeAppealResource::collection($appeals);
    }

    /**
     * PATCH /api/appeals/{appeal} — approve (strike waived) or reject.
     */
    public function review(ReviewAppealRequest $request, StrikeAppeal $appeal): StrikeAppealResource
    {
        if ($appeal->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['This appeal has already been reviewed.']]);
        }

        DB::transaction(function () use ($request, $appeal) {
            $appeal->update([
                'status' => $request->validated('status'),
                'review_note' => $request->validated('review_note'),
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $appeal->loadMissing('strike');

            if ($appeal->status === 'approved' && $appeal->strike->waived_at === null) {
                $this->strikes->waive($appeal->strike, $request->user(), 'Appeal approved');
            }
        });

        $appeal->loadMissing('user');
        SafeNotify::send($appeal->user, new AppealReviewed($appeal));

        return new StrikeAppealResource($appeal->fresh(['strike']));
    }
}
