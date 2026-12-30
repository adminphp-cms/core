<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login and logout of admin users. The session is regenerated on both,
 * so the new CSRF token is sent back to the admin front.
 */
class SessionController
{
    protected const MAX_LOGIN_ATTEMPTS = 5;

    public function __construct(protected AdminPhp $adminPhp, protected TwoFactor $twoFactor) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->adminPhp->user()?->toAdminArray()]);
    }

    /**
     * A new CSRF token for a page open longer than its session, so the login that follows is accepted.
     */
    public function token(Request $request): JsonResponse
    {
        return response()->json(['csrfToken' => $request->session()->token()])->header('Cache-Control', 'no-store');
    }

    /**
     * Logs in with a password, or asks for a code first when the user has two-factor authentication.
     */
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $throttleKey = 'adminphp-login|'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => $this->adminPhp->transChoice('messages.session.throttled', RateLimiter::availableIn($throttleKey)),
            ])->status(429);
        }

        $userToChallenge = null;

        // The callback only runs once the password is right.
        $isAuthenticated = $this->adminPhp->guard()->attemptWhen(
            ['email' => $credentials['email'], 'password' => $credentials['password']],
            function (User $user) use (&$userToChallenge): bool {
                if ($user->isActive() && $user->hasTwoFactor()) {
                    $userToChallenge = $user;
                }

                return $user->isActive() && $userToChallenge === null;
            },
            $request->boolean('remember'),
        );

        if ($userToChallenge !== null) {
            RateLimiter::clear($throttleKey);

            return $this->twoFactor->challenge($request, $userToChallenge, $request->boolean('remember'));
        }

        if (! $isAuthenticated) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['email' => $this->adminPhp->trans('messages.session.failed')]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return $this->loggedIn($request, $this->adminPhp->user());
    }

    /**
     * The code asked after the password.
     */
    public function storeTwoFactor(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string']]);

        return $this->loggedIn($request, $this->twoFactor->passChallenge($request, $validated['code']));
    }

    protected function loggedIn(Request $request, ?User $user): JsonResponse
    {
        $user?->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'data' => $user?->toAdminArray(),
            'csrfToken' => $request->session()->token(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->adminPhp->guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrfToken' => $request->session()->token()]);
    }
}
