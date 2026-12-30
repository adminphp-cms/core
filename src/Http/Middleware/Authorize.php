<?php

namespace AdminPhp\Http\Middleware;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out deactivated admin users, and those whose session was opened without the code of their
 * two-factor authentication, then runs the AdminPhp::auth() callback
 * once the admin user is authenticated.
 */
class Authorize
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminPhp = app(AdminPhp::class);

        $user = $adminPhp->user();

        if ($user !== null && (! $user->isActive() || ! app(TwoFactor::class)->isPassed($request, $user))) {
            $adminPhp->guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401);
        }

        abort_unless($adminPhp->check($request), 403);

        return $next($request);
    }
}
