<?php

namespace AdminPhp\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate as BaseAuthenticate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates admin users with their own guard, which is the default one during the request only.
 *
 * Laravel stores the id of the default guard's user in the `user_id` column of its sessions table,
 * a number made for the users of the site: the ULID of an admin user does not fit in it. The guard
 * of the site is therefore the default one again when the session is saved, after the response.
 */
class Authenticate extends BaseAuthenticate
{
    /**
     * @param  Request  $request
     * @param  string  ...$guards
     */
    public function handle($request, Closure $next, ...$guards): Response
    {
        $siteGuard = $this->auth->getDefaultDriver();

        try {
            return parent::handle($request, $next, ...$guards);
        } finally {
            $this->auth->setDefaultDriver($siteGuard);
            // The container keeps the default guard it resolved, which may be the admin's.
            app()->forgetInstance('auth.driver');
        }
    }
}
