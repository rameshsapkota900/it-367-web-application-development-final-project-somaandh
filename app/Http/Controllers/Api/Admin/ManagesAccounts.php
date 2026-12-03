<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Shared admin actions for staff and student accounts: list/search, edit,
 * deactivate, reactivate, soft delete and restore. History is always kept.
 */
trait ManagesAccounts
{
    /**
     * The role this controller manages ("staff" or "student").
     */
    abstract protected function role(): string;

    /**
     * GET /api/admin/{staff|students}?status=active|deactivated|deleted|all&search=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $this->validateListQuery($request, [
            'standing' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $query = User::query()->where('role', $this->role());

        // Default: current (not deleted) accounts; ?status=all also includes deleted ones
        match ($request->input('status')) {
            'active' => $query->where('is_active', true),
            'deactivated' => $query->where('is_active', false),
            'deleted' => $query->onlyTrashed(),
            'all' => $query->withTrashed(),
            default => null,
        };

        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->whereLike('name', $term)
                ->orWhereLike('email', $term)
                ->orWhereLike('employee_id', $term));
        }

        $this->applyFilters($request, $query);

        return UserResource::collection($query->latest()->orderByDesc('id')->paginate($request->integer('per_page', 15)));
    }

    /**
     * Extra filters for one role (e.g. banned students).
     *
     * @param  Builder<User>  $query
     */
    protected function applyFilters(Request $request, $query): void {}

    /**
     * PUT/PATCH /api/admin/{staff|students}/{user}
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $this->ensureRole($user);

        $user->update($request->validated());

        return new UserResource($user);
    }

    /**
     * PATCH .../{user}/deactivate — cannot sign in; tokens revoked; history kept.
     */
    public function deactivate(Request $request, User $user, AccountService $accounts): UserResource
    {
        $this->ensureRole($user);
        Gate::authorize('update', $user);

        return new UserResource($accounts->deactivate($user, $request->user()));
    }

    /**
     * PATCH .../{user}/activate
     */
    public function activate(User $user, AccountService $accounts): UserResource
    {
        $this->ensureRole($user);
        Gate::authorize('update', $user);

        return new UserResource($accounts->activate($user));
    }

    /**
     * DELETE .../{user} — soft delete (restorable, never hard-deleted).
     */
    public function destroy(Request $request, User $user, AccountService $accounts): Response
    {
        $this->ensureRole($user);
        Gate::authorize('delete', $user);

        $accounts->delete($user, $request->user());

        return response()->noContent();
    }

    /**
     * PATCH .../{user}/restore
     */
    public function restore(User $user, AccountService $accounts): UserResource
    {
        $this->ensureRole($user);
        Gate::authorize('restore', $user);

        return new UserResource($accounts->restore($user));
    }

    protected function ensureRole(User $user): void
    {
        abort_unless($user->role === $this->role(), 404, ucfirst($this->role()).' account not found.');
    }
}
