<?php

namespace AdminPhp\Auth;

use AdminPhp\Models\User;
use Illuminate\Http\Request;

/**
 * Ties a session to the password its user had when it was opened, so changing the password closes
 * the sessions left open elsewhere.
 */
class PasswordMark
{
    protected const KEY = 'adminphp.password';

    public function of(User $user): string
    {
        return hash('sha256', (string) $user->password);
    }

    public function put(Request $request, User $user): void
    {
        $request->session()->put(self::KEY, ['user_id' => $user->getKey(), 'password' => $this->of($user)]);
    }

    /**
     * False once the password changed. A session without a mark of this user is let in: it was opened
     * before AdminPhp kept one, or the application itself switched to another user.
     */
    public function isCurrent(Request $request, User $user): bool
    {
        $mark = $request->session()->get(self::KEY);

        return ! is_array($mark) || $mark['user_id'] !== $user->getKey() || hash_equals($mark['password'], $this->of($user));
    }
}
