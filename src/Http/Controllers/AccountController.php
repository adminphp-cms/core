<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\PasswordMark;
use AdminPhp\Http\Controllers\Concerns\ChecksCurrentPassword;
use AdminPhp\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * The logged in user's own account: name, email and password. Changing the
 * email or the password asks for the current password.
 */
class AccountController
{
    use ChecksCurrentPassword;

    public function __construct(protected AdminPhp $adminPhp) {}

    public function update(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        if ($email !== $user->email) {
            $this->ensureCurrentPassword($user, $validated['current_password'] ?? null);
        }

        $user->fill(['name' => trim($validated['name']), 'email' => $email])->save();

        return response()->json(['data' => $user->toAdminArray()]);
    }

    public function updatePassword(Request $request, PasswordMark $passwordMark): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'revokeTokens' => ['boolean'],
        ]);

        $this->ensureCurrentPassword($user, $validated['current_password']);

        // A new remember token signs out the "stay logged in" cookies of other browsers.
        $user->forceFill(['password' => $validated['password']])->setRememberToken(Str::random(60));
        $user->save();

        if ($request->boolean('revokeTokens')) {
            $user->accessTokens()->delete();
        }

        // The sessions open elsewhere keep the mark of the former password, which closes them.
        $request->session()->regenerate();
        $passwordMark->put($request, $user);

        return response()->json([
            'data' => $user->toAdminArray(),
            'csrfToken' => $request->session()->token(),
        ]);
    }

    protected function currentUser(): User
    {
        return $this->adminPhp->user() ?? abort(401);
    }
}
