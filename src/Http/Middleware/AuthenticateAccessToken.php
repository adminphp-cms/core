<?php

namespace AdminPhp\Http\Middleware;

use AdminPhp\AdminPhp;
use AdminPhp\Models\AccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the admin user of an `Authorization: Bearer` access token, for this
 * request only (no session), then runs the AdminPhp::auth() callback like the admin does.
 */
class AuthenticateAccessToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();
        $accessToken = $plainTextToken !== null ? AccessToken::findByPlainText($plainTextToken) : null;
        $user = $accessToken?->user;

        if ($user === null || ! $user->isActive()) {
            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $adminPhp = app(AdminPhp::class);
        $adminPhp->guard()->setUser($user);

        if (! $adminPhp->check($request)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($user->mustTurnOnTwoFactor()) {
            return response()->json(['message' => $adminPhp->trans('messages.two_factor.token_refused')], 403);
        }

        $accessToken->touchLastUsed();
        $adminPhp->actingVia($accessToken);

        try {
            return $next($request);
        } finally {
            // The admin is a singleton, kept from one request to the next by Octane.
            $adminPhp->actingVia(null);
        }
    }
}
