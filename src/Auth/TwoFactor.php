<?php

namespace AdminPhp\Auth;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use AdminPhp\Notifications\TwoFactorNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Two-factor authentication of the admin users: turned on by each of them with an application,
 * it asks for a code after the password, or for one of the recovery codes given that day.
 *
 * The password step alone does not log in: it is kept in the session until the code is given.
 */
class TwoFactor
{
    protected const RECOVERY_CODES = 8;

    protected const MAX_ATTEMPTS = 5;

    /** How long wrong codes are held against the user, in seconds. */
    protected const ATTEMPTS_DECAY = 300;

    /** How long the code may follow the password, in minutes. */
    protected const CHALLENGE_LIFETIME = 10;

    /** Without the characters easily taken for another one: 0, O, 1, I. */
    protected const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected const CHALLENGE_KEY = 'adminphp.two_factor_challenge';

    protected const SETUP_KEY = 'adminphp.two_factor_setup';

    protected const PASSED_KEY = 'adminphp.two_factor_passed';

    public function __construct(protected AdminPhp $adminPhp, protected Totp $totp, protected PasswordMark $passwordMark) {}

    /**
     * Keeps the password step in the session and asks for the code: nobody is logged in yet.
     */
    public function challenge(Request $request, User $user, bool $remember = false): JsonResponse
    {
        $request->session()->regenerate();
        $request->session()->put(self::CHALLENGE_KEY, [
            'user_id' => $user->getKey(),
            // The step is worth nothing once the password has changed.
            'password' => $this->passwordMark->of($user),
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::CHALLENGE_LIFETIME)->getTimestamp(),
        ]);

        return response()->json(['twoFactor' => true, 'csrfToken' => $request->session()->token()]);
    }

    /**
     * Checks the code following the password step of the session, then logs its user in.
     *
     * @throws ValidationException
     */
    public function passChallenge(Request $request, #[SensitiveParameter] string $code): User
    {
        $challenge = $request->session()->get(self::CHALLENGE_KEY);
        $user = is_array($challenge) && $challenge['expires_at'] > now()->getTimestamp() ? User::query()->find($challenge['user_id']) : null;

        if ($user === null || ! $user->isActive() || ! $user->hasTwoFactor() || ! hash_equals($challenge['password'], $this->passwordMark->of($user))) {
            $request->session()->forget(self::CHALLENGE_KEY);

            throw ValidationException::withMessages(['expired' => $this->adminPhp->trans('messages.two_factor.expired')]);
        }

        $this->ensureValidCode($user, $code);

        $request->session()->forget(self::CHALLENGE_KEY);
        $this->adminPhp->guard()->login($user, $challenge['remember']);
        $request->session()->regenerate();
        $this->markPassed($request, $user);

        return $user;
    }

    /**
     * Notes in the session that its user gave a code. It no longer counts once two-factor
     * authentication is turned on again.
     */
    public function markPassed(Request $request, User $user): void
    {
        $request->session()->put(self::PASSED_KEY, $this->passedMark($user));
    }

    /**
     * Whether the session may be used: opened with a code, when its user has two-factor authentication.
     */
    public function isPassed(Request $request, User $user): bool
    {
        return ! $user->hasTwoFactor() || $request->session()->get(self::PASSED_KEY) === $this->passedMark($user);
    }

    /**
     * Refuses a wrong code, already used, or given after too many wrong ones. Takes the code of
     * the application or a recovery code, which only works once.
     *
     * @throws ValidationException
     */
    public function ensureValidCode(User $user, #[SensitiveParameter] string $code): void
    {
        $limiterKey = 'adminphp-two-factor|'.$user->getKey();

        // Counted before the code is checked, so requests sent together cannot go past the limit.
        if (RateLimiter::hit($limiterKey, self::ATTEMPTS_DECAY) > self::MAX_ATTEMPTS) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($limiterKey) / 60));

            throw ValidationException::withMessages(['code' => $this->adminPhp->transChoice('messages.two_factor.throttled', $minutes)])->status(429);
        }

        if (! $this->useCode($user, $code)) {
            throw ValidationException::withMessages(['code' => $this->adminPhp->trans('messages.two_factor.wrong_code')]);
        }

        RateLimiter::clear($limiterKey);
    }

    /**
     * Makes the secret to add to the application: the first one, or that of another phone. Nothing
     * changes for the user until confirm().
     *
     * @return array{secret: string, uri: string, qrCode: string}
     */
    public function setUp(Request $request, User $user): array
    {
        $secret = $this->totp->generateSecret();
        $issuer = (string) config('app.name');

        $request->session()->put(self::SETUP_KEY, [
            // Worth nothing once two-factor authentication changed in the meantime.
            'mark' => $this->passedMark($user),
            'secret' => Crypt::encryptString($secret),
        ]);

        return [
            'secret' => $secret,
            'uri' => $this->totp->uri($issuer, $user->email, $secret),
            'qrCode' => $this->totp->qrCode($issuer, $user->email, $secret),
        ];
    }

    /**
     * Turns two-factor authentication on, or moves it to another phone, once the application gives a right code, and logs the
     * other sessions of the user out.
     *
     * @return array<int, string> The recovery codes, which cannot be read again.
     *
     * @throws ValidationException
     */
    public function confirm(Request $request, User $user, #[SensitiveParameter] string $code): array
    {
        $setup = $request->session()->get(self::SETUP_KEY);

        if (! is_array($setup) || $setup['mark'] !== $this->passedMark($user)) {
            throw ValidationException::withMessages(['expired' => $this->adminPhp->trans('messages.two_factor.expired')]);
        }

        $secret = Crypt::decryptString($setup['secret']);
        $step = $this->totp->verify($secret, $this->normalize($code));

        if ($step === null) {
            throw ValidationException::withMessages(['code' => $this->adminPhp->trans('messages.two_factor.wrong_code')]);
        }

        $event = $user->hasTwoFactor() ? 'replaced' : 'enabled';
        $recoveryCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map($this->hash(...), $recoveryCodes),
            'two_factor_last_step' => $step,
            'two_factor_enabled_at' => now(),
        ]);
        // The "stay logged in" cookies handed out so far were given without a code.
        $user->setRememberToken(Str::random(60));
        $user->save();

        $request->session()->forget(self::SETUP_KEY);
        $this->markPassed($request, $user);
        $this->notify($user, $event);

        return $recoveryCodes;
    }

    /**
     * @return array<int, string>
     */
    public function renewRecoveryCodes(User $user): array
    {
        $recoveryCodes = $this->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $recoveryCodes)])->save();

        return $recoveryCodes;
    }

    /**
     * @param  'disabled'|'reset'  $event  Turned off by the user, or by somebody else for them.
     */
    public function disable(User $user, string $event = 'disabled'): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
            'two_factor_enabled_at' => null,
        ])->save();

        $this->notify($user, $event);
    }

    /**
     * Whether the code is right, in which case it cannot be used again.
     */
    protected function useCode(User $user, string $code): bool
    {
        $code = $this->normalize($code);

        // Locked, so the same code sent twice at once is only taken once.
        [$isValid, $isRecoveryCode] = DB::connection($user->getConnectionName())->transaction(function () use ($user, $code): array {
            $locked = User::query()->lockForUpdate()->find($user->getKey());

            if ($locked === null || ! $locked->hasTwoFactor()) {
                return [false, false];
            }

            if (ctype_digit($code)) {
                $step = $this->totp->verify((string) $locked->two_factor_secret, $code, $locked->two_factor_last_step);

                if ($step !== null) {
                    $locked->forceFill(['two_factor_last_step' => $step])->save();
                }

                return [$step !== null, false];
            }

            $hashes = $locked->two_factor_recovery_codes ?? [];
            $left = array_values(array_filter($hashes, fn (string $hash): bool => ! hash_equals($hash, $this->hash($code))));

            if (count($left) === count($hashes)) {
                return [false, false];
            }

            $locked->forceFill(['two_factor_recovery_codes' => $left])->save();

            return [true, true];
        });

        if ($isValid) {
            $user->refresh();
        }

        if ($isRecoveryCode) {
            $this->notify($user, 'recovery_code_used');
        }

        return $isValid;
    }

    /**
     * @return array<int, string>
     */
    protected function generateRecoveryCodes(): array
    {
        $part = fn (): string => implode('', array_map(
            fn (): string => self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)],
            range(1, 5),
        ));

        return array_map(fn (): string => $part().'-'.$part(), range(1, self::RECOVERY_CODES));
    }

    protected function hash(string $recoveryCode): string
    {
        return hash('sha256', $this->normalize($recoveryCode));
    }

    /**
     * Codes may be typed with spaces, a dash or in lower case.
     */
    protected function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    protected function passedMark(User $user): string
    {
        return $user->getKey().'|'.$user->two_factor_enabled_at?->getTimestamp();
    }

    /**
     * A mail server that does not answer must not keep the user from their recovery codes.
     */
    protected function notify(User $user, string $event): void
    {
        rescue(fn () => $user->notify(new TwoFactorNotification($event)));
    }
}
