<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use AdminPhp\Notifications\AccessTokensRevokedNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * "Forgotten password" links and the page where a user chooses their password,
 * from such a link or from an invitation. Choosing it logs the user in, after a code when they
 * have two-factor authentication: reading their emails is not enough.
 */
class PasswordController
{
    public function __construct(protected AdminPhp $adminPhp, protected TwoFactor $twoFactor) {}

    /**
     * Always answers the same way, so the form does not reveal which emails have an account.
     */
    public function forgot(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email']]);

        $user = User::query()->where('email', mb_strtolower(trim($validated['email'])))->first();

        if ($user?->isActive()) {
            $this->adminPhp->passwordBroker()->sendResetLink(['email' => $user->email]);
        }

        return response()->json(['message' => app(AdminPhp::class)->trans('messages.passwords.link_sent')]);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'invitation' => ['boolean'],
        ]);

        $broker = $request->boolean('invitation') ? AdminPhp::INVITATION_BROKER : AdminPhp::PASSWORD_BROKER;
        $user = User::query()->where('email', mb_strtolower(trim($validated['email'])))->first();

        if ($user === null || ! $user->isActive()) {
            throw ValidationException::withMessages(['token' => $this->invalidLinkMessage()]);
        }

        $status = $this->adminPhp->passwordBroker($broker)->reset(
            [
                'email' => $user->email,
                'token' => $validated['token'],
                'password' => $validated['password'],
            ],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => $this->invalidLinkMessage()]);
        }

        // The password was changed on another instance of the user.
        $user->refresh();

        if ($broker === AdminPhp::PASSWORD_BROKER) {
            $this->revokeAccessTokens($user);
        }

        if ($user->hasTwoFactor()) {
            return $this->twoFactor->challenge($request, $user);
        }

        $this->adminPhp->guard()->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'data' => $user->toAdminArray(),
            'csrfToken' => $request->session()->token(),
        ]);
    }

    /**
     * A forgotten password may be one somebody else changed: the access tokens they made with the
     * account must not outlive it.
     */
    protected function revokeAccessTokens(User $user): void
    {
        $names = $user->accessTokens()->get()
            ->reject(fn (AccessToken $accessToken): bool => $accessToken->isExpired())
            ->pluck('name')
            ->all();

        $user->accessTokens()->delete();

        if ($names !== []) {
            // A mail server that does not answer must not keep the user from logging in.
            rescue(fn () => $user->notify(new AccessTokensRevokedNotification($names)));
        }
    }

    protected function invalidLinkMessage(): string
    {
        return app(AdminPhp::class)->trans('messages.passwords.link_invalid');
    }
}
