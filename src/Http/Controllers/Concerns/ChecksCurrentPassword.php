<?php

namespace AdminPhp\Http\Controllers\Concerns;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Asks for the password of the logged in user again before a sensitive change.
 */
trait ChecksCurrentPassword
{
    /**
     * @throws ValidationException
     */
    protected function ensureCurrentPassword(User $user, #[SensitiveParameter] ?string $currentPassword): void
    {
        if ($currentPassword === null || $user->password === null || ! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages(['current_password' => app(AdminPhp::class)->trans('messages.account.wrong_current_password')]);
        }
    }
}
