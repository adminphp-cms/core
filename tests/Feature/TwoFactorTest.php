<?php

use AdminPhp\AdminPhp;
use AdminPhp\Auth\Totp;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use AdminPhp\Notifications\TwoFactorNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    Cache::flush();
    $this->freezeSecond();
});

function twoFactorUser(array $attributes = []): User
{
    return User::factory()->withTwoFactor()->create(['email' => 'claire@example.com', 'password' => 'secret-password', ...$attributes]);
}

/**
 * The code the application of the user shows, now or some periods of 30 seconds away.
 */
function appCode(User $user, int $periods = 0): string
{
    $totp = app(Totp::class);

    return $totp->code($user->two_factor_secret, $totp->currentStep() + $periods);
}

function logInWithPassword(bool $remember = false): TestResponse
{
    return test()->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'secret-password', 'remember' => $remember]);
}

function sendCode(string $code): TestResponse
{
    return test()->postJson('/admin/api/session/two-factor', ['code' => $code]);
}

/** Forgets the user the guard keeps in memory from one test request to the next. */
function forgetGuard(): void
{
    auth()->forgetGuards();
}

it('makes the codes of the RFC 6238', function (int $time, string $code) {
    $totp = app(Totp::class);

    expect($totp->code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv($time, 30)))->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']]);

it('makes a different secret of 160 bits each time', function () {
    $totp = app(Totp::class);

    expect($totp->generateSecret())->toMatch('/^[A-Z2-7]{32}$/')->not->toBe($totp->generateSecret());
});

it('asks for the code after the password, without logging in before it', function () {
    $user = twoFactorUser();

    logInWithPassword()->assertOk()->assertJsonPath('twoFactor', true)->assertJsonMissingPath('data')->assertJsonStructure(['csrfToken']);
    $this->assertGuest('adminphp');
    $this->getJson('/admin/api/modules')->assertUnauthorized();

    sendCode(appCode($user))->assertOk()->assertJsonPath('data.hasTwoFactor', true)->assertJsonStructure(['csrfToken']);
    $this->assertAuthenticatedAs($user, 'adminphp');
    $this->getJson('/admin/api/modules')->assertOk();

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('does not ask for a code when the password is wrong', function () {
    twoFactorUser();

    $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'wrong'])->assertUnprocessable()->assertJsonMissingPath('twoFactor');
    sendCode('123456')->assertUnprocessable()->assertJsonValidationErrors(['expired']);
});

it('takes the code just before and just after, for a clock slightly off, no further', function (int $periods, bool $isAccepted) {
    $user = twoFactorUser();
    logInWithPassword();

    $isAccepted ? sendCode(appCode($user, $periods))->assertOk() : sendCode(appCode($user, $periods))->assertJsonValidationErrors(['code']);
})->with([[-2, false], [-1, true], [1, true], [2, false]]);

it('takes a code only once', function () {
    $user = twoFactorUser();
    $code = appCode($user);
    logInWithPassword();
    sendCode($code)->assertOk();
    $this->deleteJson('/admin/api/session')->assertOk();

    logInWithPassword();
    sendCode($code)->assertJsonValidationErrors(['code']);

    $this->travel(30)->seconds();
    sendCode(appCode($user))->assertOk();
});

it('stops taking codes after 5 wrong ones, even the right one, from any browser', function () {
    $user = twoFactorUser();
    logInWithPassword();

    foreach (range(1, 5) as $ignored) {
        sendCode('000000')->assertUnprocessable();
    }

    $this->flushSession();
    logInWithPassword();
    sendCode(appCode($user))->assertTooManyRequests()->assertJsonValidationErrors(['code']);
    $this->assertGuest('adminphp');

    $this->travel(6)->minutes();
    sendCode(appCode($user))->assertOk();
});

it('forgets the password step after 10 minutes, or once the password or the account changed', function (Closure $change) {
    $user = twoFactorUser();
    logInWithPassword();
    $change($this, $user);

    sendCode(appCode($user))->assertJsonValidationErrors(['expired']);
    $this->assertGuest('adminphp');
})->with([
    'too late' => fn ($test, $user) => $test->travel(11)->minutes(),
    'password changed' => fn ($test, $user) => $user->update(['password' => 'another-password']),
    'deactivated' => fn ($test, $user) => $user->deactivate(),
]);

it('takes each recovery code once, typed any way, and tells the user', function () {
    $user = twoFactorUser();
    logInWithPassword();
    sendCode(' aaaaa bbbbb ')->assertOk();
    $this->deleteJson('/admin/api/session');

    Notification::assertSentTo($user, TwoFactorNotification::class, fn ($notification) => $notification->event === 'recovery_code_used');
    logInWithPassword();
    sendCode('AAAAA-BBBBB')->assertJsonValidationErrors(['code']);
    sendCode('CCCCC-DDDDD')->assertOk();
});

it('asks for the code after a forgotten password too', function () {
    $user = twoFactorUser();
    $token = app(AdminPhp::class)->passwordBroker()->createToken($user);

    $this->postJson('/admin/api/password/reset', ['token' => $token, 'email' => $user->email, 'password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertOk()
        ->assertJsonPath('twoFactor', true)
        ->assertJsonMissingPath('data');
    $this->assertGuest('adminphp');

    sendCode(appCode($user))->assertOk();
    $this->assertAuthenticatedAs($user, 'adminphp');
});

it('keeps the browser logged in without a new code when asked to', function () {
    $user = twoFactorUser();
    logInWithPassword(remember: true);
    $cookie = sendCode(appCode($user))->assertOk()->getCookie(auth('adminphp')->getRecallerName(), false);

    // The session ends, only the cookie stays.
    $this->flushSession();
    forgetGuard();

    $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    $this->getJson('/admin/api/session')->assertOk()->assertJsonPath('data.id', $user->id);
    forgetGuard();
    $this->getJson('/admin/api/session')->assertOk();
});

it('refuses a session opened without the code', function () {
    $user = twoFactorUser();
    auth('adminphp')->login($user);

    $this->getJson('/admin/api/modules')->assertUnauthorized();
    $this->assertGuest('adminphp');
});

it('turns on once a first code is given, and logs the other sessions out', function () {
    $user = User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);
    $rememberToken = $user->getRememberToken();
    AccessToken::issue($user, 'Claude');
    logInWithPassword()->assertJsonPath('data.hasTwoFactor', false);

    $this->postJson('/admin/api/account/two-factor', ['current_password' => 'wrong'])->assertJsonValidationErrors(['current_password']);
    $setup = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'secret-password'])->assertOk();
    $secret = $setup->json('data.secret');

    expect($setup->json('data.uri'))->toStartWith('otpauth://totp/')->toContain("secret={$secret}", 'claire%40example.com')
        ->and($setup->headers->get('Cache-Control'))->toContain('no-store')
        ->and($user->fresh()->hasTwoFactor())->toBeFalse();

    $this->putJson('/admin/api/account/two-factor', ['code' => '000000'])->assertJsonValidationErrors(['code']);
    expect($user->fresh()->hasTwoFactor())->toBeFalse();

    $totp = app(Totp::class);
    $response = $this->putJson('/admin/api/account/two-factor', ['code' => $totp->code($secret, $totp->currentStep())])->assertOk()->assertJsonPath('data.user.hasTwoFactor', true);
    $codes = $response->json('data.recoveryCodes');
    $stored = (array) DB::table('adminphp_users')->sole();

    expect($codes)->toHaveCount(8)->each->toMatch('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/')
        ->and(array_unique($codes))->toHaveCount(8)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(json_encode($stored))->not->toContain($secret)->not->toContain($codes[0])
        ->and(json_encode($user->fresh()))->not->toContain('two_factor_secret')->not->toContain('two_factor_recovery_codes')
        ->and($user->fresh()->getRememberToken())->not->toBe($rememberToken)
        ->and($user->accessTokens()->count())->toBe(1);
    Notification::assertSentTo($user, TwoFactorNotification::class, fn ($notification) => $notification->event === 'enabled');

    $this->getJson('/admin/api/modules')->assertOk();

    // Another browser, logged in before.
    session()->forget('adminphp.two_factor_passed');
    $this->getJson('/admin/api/modules')->assertUnauthorized();
});

it('revokes the access tokens when turned on, if asked to', function () {
    $user = User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);
    AccessToken::issue($user, 'Claude');
    AccessToken::issue(User::factory()->create(), 'Other');
    logInWithPassword();
    $secret = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'secret-password'])->json('data.secret');
    $totp = app(Totp::class);

    $this->putJson('/admin/api/account/two-factor', ['code' => $totp->code($secret, $totp->currentStep()), 'revokeTokens' => true])->assertOk();

    expect(AccessToken::query()->pluck('name')->all())->toBe(['Other']);
});

it('cannot be set up again without a code while it is on', function () {
    $user = twoFactorUser();
    logInWithPassword();
    sendCode(appCode($user));

    $this->postJson('/admin/api/account/two-factor', ['current_password' => 'secret-password'])->assertJsonValidationErrors(['code']);
    $this->putJson('/admin/api/account/two-factor', ['code' => '000000'])->assertJsonValidationErrors(['expired']);
});

it('gives new recovery codes against a code, which replace the others', function () {
    $user = twoFactorUser();
    logInWithPassword();
    sendCode(appCode($user));

    $this->getJson('/admin/api/account/two-factor')->assertOk()->assertExactJson(['data' => ['enabled' => true, 'recoveryCodesLeft' => 2]]);
    $this->postJson('/admin/api/account/two-factor/recovery-codes', ['code' => '000000'])->assertJsonValidationErrors(['code']);

    $this->travel(30)->seconds();
    $codes = $this->postJson('/admin/api/account/two-factor/recovery-codes', ['code' => appCode($user)])->assertOk()->json('data.recoveryCodes');
    $this->getJson('/admin/api/account/two-factor')->assertJsonPath('data.recoveryCodesLeft', 8);
    $this->deleteJson('/admin/api/session');

    logInWithPassword();
    sendCode('AAAAA-BBBBB')->assertJsonValidationErrors(['code']);
    sendCode($codes[3])->assertOk();
});

it('turns off with the password and a code', function () {
    $user = twoFactorUser();
    logInWithPassword();
    sendCode(appCode($user));
    $this->travel(30)->seconds();

    $this->deleteJson('/admin/api/account/two-factor', ['current_password' => 'wrong', 'code' => appCode($user)])->assertJsonValidationErrors(['current_password']);
    $this->deleteJson('/admin/api/account/two-factor', ['current_password' => 'secret-password', 'code' => '000000'])->assertJsonValidationErrors(['code']);
    $this->deleteJson('/admin/api/account/two-factor', ['current_password' => 'secret-password', 'code' => appCode($user)])->assertOk()->assertJsonPath('data.hasTwoFactor', false);

    $user->refresh();
    expect($user->hasTwoFactor())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull();
    Notification::assertSentTo($user, TwoFactorNotification::class, fn ($notification) => $notification->event === 'disabled');
});

it('asks for a code to make an access token, while the tokens themselves need none', function () {
    $user = twoFactorUser();
    $token = AccessToken::issue($user, 'Claude')['plainTextToken'];
    logInWithPassword();
    sendCode(appCode($user));
    $this->travel(30)->seconds();
    $values = ['name' => 'Codex', 'days' => 30, 'canWrite' => false];

    $this->postJson('/admin/api/account/tokens', $values)->assertJsonValidationErrors(['code']);
    $this->postJson('/admin/api/account/tokens', [...$values, 'code' => '000000'])->assertJsonValidationErrors(['code']);
    $this->postJson('/admin/api/account/tokens', [...$values, 'code' => appCode($user)])->assertCreated();

    forgetGuard();
    $this->postJson('/admin/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []], ['Authorization' => "Bearer {$token}"])->assertOk();
});

it('lets an admin reset the one of somebody else, with their own password', function () {
    $user = twoFactorUser();
    $admin = actingAsAdmin();

    expect(collect($this->getJson('/admin/api/users')->json('data'))->pluck('hasTwoFactor', 'id')->all())->toEqual([$user->id => true, $admin->id => false]);

    $this->deleteJson("/admin/api/users/{$user->id}/two-factor", ['current_password' => 'wrong'])->assertJsonValidationErrors(['current_password']);
    $this->deleteJson("/admin/api/users/{$user->id}/two-factor", ['current_password' => 'password'])->assertOk()->assertJsonPath('data.hasTwoFactor', false);
    $this->deleteJson("/admin/api/users/{$admin->id}/two-factor", ['current_password' => 'password'])->assertJsonValidationErrors(['user']);

    expect($user->fresh()->hasTwoFactor())->toBeFalse();
    Notification::assertSentTo($user, TwoFactorNotification::class, fn ($notification) => $notification->event === 'reset');
});

it('does not let an editor reset the one of somebody else', function () {
    $user = twoFactorUser();
    $this->actingAs(User::factory()->editor()->create(), 'adminphp');

    $this->deleteJson("/admin/api/users/{$user->id}/two-factor", ['current_password' => 'password'])->assertForbidden();
    expect($user->fresh()->hasTwoFactor())->toBeTrue();
});

it('resets from the command line', function () {
    $user = twoFactorUser();

    $this->artisan('adminphp:two-factor:reset', ['email' => 'nobody@example.com'])->assertFailed();
    $this->artisan('adminphp:two-factor:reset', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->hasTwoFactor())->toBeFalse();
    logInWithPassword()->assertOk()->assertJsonPath('data.hasTwoFactor', false);
});

it('writes its emails in the language of the admin', function (string $event) {
    config(['adminphp.locale' => 'fr']);
    $mail = (new TwoFactorNotification($event))->toMail(User::factory()->make());

    expect($mail->subject)->not->toContain('notifications.')->toContain('ouble authentification')
        ->and(implode(' ', $mail->introLines))->not->toContain('notifications.');
})->with(['enabled', 'replaced', 'disabled', 'reset', 'recovery_code_used']);

it('turns on even when the email cannot be sent', function () {
    Notification::swap(new class
    {
        public function __call(string $method, array $arguments): void
        {
            throw new RuntimeException('No mail server');
        }
    });
    $user = User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);
    logInWithPassword();
    $secret = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'secret-password'])->json('data.secret');
    $totp = app(Totp::class);

    $this->putJson('/admin/api/account/two-factor', ['code' => $totp->code($secret, $totp->currentStep())])->assertOk()->assertJsonCount(8, 'data.recoveryCodes');
});

it('adds its columns to the users of an older install, and lets them log in before that', function () {
    User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);
    $columns = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_enabled_at'];
    Schema::table('adminphp_users', fn (Blueprint $table) => $table->dropColumn($columns));
    User::preventAccessingMissingAttributes();

    try {
        logInWithPassword()->assertOk()->assertJsonPath('data.hasTwoFactor', false);
    } finally {
        User::preventAccessingMissingAttributes(false);
    }

    $migration = require __DIR__.'/../../database/migrations/add_two_factor_to_adminphp_users_table.php';
    $migration->up();
    $migration->up();

    expect(Schema::hasColumns('adminphp_users', $columns))->toBeTrue();
});
