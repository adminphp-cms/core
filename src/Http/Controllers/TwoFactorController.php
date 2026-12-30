<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Http\Controllers\Concerns\ChecksCurrentPassword;
use AdminPhp\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The two-factor authentication of the logged in user: turning it on takes their password, then
 * a first code; changing it afterwards, to use another phone for instance, takes a code.
 */
class TwoFactorController
{
    use ChecksCurrentPassword;

    public function __construct(protected AdminPhp $adminPhp, protected TwoFactor $twoFactor) {}

    public function show(): JsonResponse
    {
        $user = $this->currentUser();

        return response()->json(['data' => [
            'enabled' => $user->hasTwoFactor(),
            'recoveryCodesLeft' => $user->hasTwoFactor() ? count($user->two_factor_recovery_codes ?? []) : 0,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => [$user->hasTwoFactor() ? 'required' : 'nullable', 'string'],
        ]);
        $this->ensureCurrentPassword($user, $validated['current_password']);

        if ($user->hasTwoFactor()) {
            $this->twoFactor->ensureValidCode($user, $validated['code']);
        }

        return response()->json(['data' => $this->twoFactor->setUp($request, $user)])->header('Cache-Control', 'no-store');
    }

    /**
     * One of the two responses holding the recovery codes, which cannot be read again.
     */
    public function confirm(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate(['code' => ['required', 'string'], 'revokeTokens' => ['boolean']]);
        $recoveryCodes = $this->twoFactor->confirm($request, $user, $validated['code']);

        if ($request->boolean('revokeTokens')) {
            $user->accessTokens()->delete();
        }

        return response()->json(['data' => ['user' => $user->toAdminArray(), 'recoveryCodes' => $recoveryCodes]])->header('Cache-Control', 'no-store');
    }

    public function renewRecoveryCodes(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $this->ensureEnabled($user);

        $validated = $request->validate(['code' => ['required', 'string']]);
        $this->twoFactor->ensureValidCode($user, $validated['code']);

        return response()->json(['data' => ['recoveryCodes' => $this->twoFactor->renewRecoveryCodes($user)]])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $this->ensureEnabled($user);
        abort_if($user->requiresTwoFactor(), 403, $this->adminPhp->trans('messages.two_factor.cannot_disable'));

        $validated = $request->validate(['current_password' => ['required', 'string'], 'code' => ['required', 'string']]);
        $this->ensureCurrentPassword($user, $validated['current_password']);
        $this->twoFactor->ensureValidCode($user, $validated['code']);

        $this->twoFactor->disable($user);

        return response()->json(['data' => $user->toAdminArray()]);
    }

    protected function currentUser(): User
    {
        return $this->adminPhp->user() ?? abort(401);
    }

    /**
     * Another tab may have changed it since the page was loaded.
     */
    protected function ensureEnabled(User $user): void
    {
        abort_unless($user->hasTwoFactor(), 409, $this->adminPhp->trans('messages.two_factor.changed'));
    }
}
