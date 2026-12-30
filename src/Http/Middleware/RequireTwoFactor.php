<?php

namespace AdminPhp\Http\Middleware;

use AdminPhp\AdminPhp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps out the users who must turn on two-factor authentication until they do
 * (`adminphp.two_factor.required`). `twoFactorRequired` leads the admin to the page doing it.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminPhp = app(AdminPhp::class);

        if ($adminPhp->user()?->mustTurnOnTwoFactor()) {
            return response()->json(['message' => $adminPhp->trans('messages.two_factor.required'), 'twoFactorRequired' => true], 403);
        }

        return $next($request);
    }
}
