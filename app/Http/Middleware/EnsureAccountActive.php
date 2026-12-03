<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account is blocked on its very next request, even with a
 * token issued before the deactivation (the token is revoked as well).
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_active === false) {
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            return response()->json([
                'message' => 'Your account has been deactivated. Contact the laundry office.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
