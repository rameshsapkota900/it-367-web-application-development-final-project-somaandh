<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The in-app notification centre (bell icon) for the signed-in user.
 */
class NotificationController extends Controller
{
    /**
     * GET /api/notifications?unread=1
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->validateListQuery($request);
        $user = $request->user();

        $notifications = $user->notifications()
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->paginate($request->integer('per_page', 20));

        return NotificationResource::collection($notifications)
            ->additional(['meta' => ['unread_count' => $user->unreadNotifications()->count()]]);
    }

    /**
     * PATCH /api/notifications/{id}/read
     */
    public function read(Request $request, string $id): NotificationResource
    {
        // The route only matches uuids, so a malformed id is a 404 and never reaches the uuid column
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return new NotificationResource($notification);
    }

    /**
     * POST /api/notifications/read-all
     */
    public function readAll(Request $request): JsonResponse
    {
        $count = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.', 'updated' => $count]);
    }
}
