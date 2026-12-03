<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Token-based authentication with Laravel Sanctum.
 *
 * The frontend sends the token it receives here in every request:
 *   Authorization: Bearer <token>
 */
class AuthController extends Controller
{
    /**
     * Failed logins allowed per email before it is locked, and the lock length.
     */
    private const MAX_FAILED_LOGINS = 5;

    private const LOCK_SECONDS = 900;

    public function register(RegisterRequest $request): JsonResponse
    {
        // Self-registration always creates a student; the role is never taken from the request
        $user = User::create($request->safe()->only(['name', 'email', 'password']) + ['role' => 'student']);

        // The response describes the new user to themself, so show their own profile fields
        request()->setUserResolver(fn () => $user);

        return response()->json([
            'user' => new UserResource($user),
            'token' => $user->createToken('api')->plainTextToken,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $email = strtolower((string) $request->validated('email'));
        $lockKey = 'login-email:'.sha1($email);

        if (RateLimiter::tooManyAttempts($lockKey, self::MAX_FAILED_LOGINS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($lockKey) / 60);

            throw ValidationException::withMessages([
                'email' => ["Too many failed sign-in attempts. Try again in {$minutes} minutes."],
            ])->status(429);
        }

        // Case-insensitive, so accounts created with a capital letter can still sign in
        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            RateLimiter::hit($lockKey, self::LOCK_SECONDS);

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        RateLimiter::clear($lockKey);

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['This account has been deactivated. Contact the laundry office.'],
            ])->status(403);
        }

        request()->setUserResolver(fn () => $user);

        return response()->json([
            'user' => new UserResource($user),
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Revoke only the token used for this request.
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /**
     * Sign out on every device (revokes all tokens).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $count = $request->user()->tokens()->delete();

        return response()->json(['message' => 'Logged out on all devices.', 'revoked_tokens' => $count]);
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * A student saves their own student ID and room number.
     */
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        // Not mass assignable on purpose: only this endpoint (and only for the signed-in student) sets them
        $user->forceFill($request->validated())->save();

        return new UserResource($user->fresh());
    }

    /**
     * Change your own password. Other devices are signed out; this one stays signed in.
     */
    public function changePassword(ChangePasswordRequest $request, AccountService $accounts): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        $accounts->changePassword(
            $request->user(),
            $request->validated('password'),
            is_object($token) && isset($token->id) ? $token->id : null,
        );

        return response()->json([
            'message' => 'Password changed. Other devices have been signed out.',
            'user' => new UserResource($request->user()->fresh()),
        ]);
    }
}
