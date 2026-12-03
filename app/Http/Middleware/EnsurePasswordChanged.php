<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff created by an admin sign in with a temporary password and must choose
 * their own before using anything else.
 */
class EnsurePasswordChanged
{
    /**
     * Routes still allowed while a password change is pending.
     *
     * @var list<string>
     */
    protected array $allowed = ['api/user', 'api/user/password', 'api/logout', 'api/logout-all'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->is(...$this->allowed)) {
            return response()->json([
                'message' => 'You must change your temporary password first.',
                'must_change_password' => true,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
