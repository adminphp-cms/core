<?php

namespace AdminPhp\Http\Middleware;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\PasswordMark;
use AdminPhp\Auth\TwoFactor;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out deactivated admin users, and closes a session opened with a former password or without
 * the code of the two-factor authentication, then runs the AdminPhp::auth() callback once the
 * admin user is authenticated.
 */
class Authorize
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminPhp = app(AdminPhp::class);

        $user = $adminPhp->user();

        $passwordMark = app(PasswordMark::class);

        if ($user !== null && (! $user->isActive() || ! $passwordMark->isCurrent($request, $user) || ! app(TwoFactor::class)->isPassed($request, $user))) {
            $guard = $adminPhp->guard();
            // logout() would also end the "stay logged in" cookies of the other browsers.
            $guard instanceof SessionGuard ? $guard->logoutCurrentDevice() : $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401);
        }

        if ($user !== null) {
            $passwordMark->put($request, $user);
        }

        abort_unless($adminPhp->check($request), 403);

        return $next($request);
    }
}
