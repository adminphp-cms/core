<?php

use AdminPhp\AdminPhp;
use AdminPhp\Auth\Totp;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use AdminPhp\Notifications\TwoFactorNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    Cache::flush();
    $this->freezeSecond();
    config(['adminphp.two_factor.required' => true]);
});

/** Logs in through the API, as the admin does. */
function logInAs(User $user, ?string $code = null): void
{
    test()->postJson('/admin/api/session', ['email' => $user->email, 'password' => 'password'])->assertOk();

    if ($code !== null) {
        test()->postJson('/admin/api/session/two-factor', ['code' => $code])->assertOk();
    }
}

function codeOf(string $secret): string
{
    $totp = app(Totp::class);

    return $totp->code($secret, $totp->currentStep());
}

it('tells who must have it, from the configuration', function (mixed $required, bool $isForAdmins, bool $isForEditors) {
    config(['adminphp.two_factor.required' => $required]);

    expect(User::factory()->create()->requiresTwoFactor())->toBe($isForAdmins)
        ->and(User::factory()->editor()->create()->requiresTwoFactor())->toBe($isForEditors);
})->with([
    'not set' => [null, false, false],
    'empty' => ['', false, false],
    'false' => [false, false, false],
    'admins' => ['admin', true, false],
    'true' => [true, true, true],
    '1' => ['1', true, true],
    // Rather too strict than silently off.
    'a typing error' => ['admins', true, true],
]);

it('requires nothing by default', function () {
    expect((require __DIR__.'/../../config/adminphp.php')['two_factor']['required'])->toBeFalse();
});

it('only lets a user who must turn it on do that', function () {
    $user = User::factory()->create();
    logInAs($user);

    $this->getJson('/admin/api/session')->assertOk()->assertJsonPath('data.requiresTwoFactor', true)->assertJsonPath('data.hasTwoFactor', false);

    foreach ([['GET', 'modules'], ['GET', 'users'], ['GET', 'medias'], ['GET', 'modules/article/items'], ['PUT', 'account'], ['PUT', 'account/password'], ['POST', 'account/tokens']] as [$method, $path]) {
        $this->json($method, "/admin/api/{$path}")->assertForbidden()->assertJsonPath('twoFactorRequired', true);
    }

    $secret = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'password'])->assertOk()->json('data.secret');
    $this->putJson('/admin/api/account/two-factor', ['code' => codeOf($secret)])->assertOk();

    $this->getJson('/admin/api/modules')->assertOk();
});

it('lets the user log out before turning it on', function () {
    logInAs(User::factory()->create());

    $this->deleteJson('/admin/api/session')->assertOk();
    $this->assertGuest('adminphp');
});

it('leaves editors alone when only admins must have it', function () {
    config(['adminphp.two_factor.required' => 'admin']);
    logInAs(User::factory()->editor()->create());

    $this->getJson('/admin/api/modules')->assertOk();
});

it('cannot be turned off by a user who must have it', function () {
    $user = User::factory()->withTwoFactor()->create();
    logInAs($user, codeOf($user->two_factor_secret));
    $this->travel(30)->seconds();

    $this->deleteJson('/admin/api/account/two-factor', ['current_password' => 'password', 'code' => codeOf($user->two_factor_secret)])->assertForbidden();
    expect($user->fresh()->hasTwoFactor())->toBeTrue();
});

it('moves to another phone with the password and a code, without being off in between', function (bool $isRequired) {
    config(['adminphp.two_factor.required' => $isRequired]);
    $user = User::factory()->withTwoFactor()->create();
    $oldSecret = $user->two_factor_secret;
    logInAs($user, codeOf($oldSecret));
    $this->travel(30)->seconds();

    $this->postJson('/admin/api/account/two-factor', ['current_password' => 'password'])->assertJsonValidationErrors(['code']);
    $this->postJson('/admin/api/account/two-factor', ['current_password' => 'password', 'code' => '000000'])->assertJsonValidationErrors(['code']);
    $newSecret = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'password', 'code' => codeOf($oldSecret)])->assertOk()->json('data.secret');

    expect($user->fresh()->two_factor_secret)->toBe($oldSecret);

    $this->putJson('/admin/api/account/two-factor', ['code' => codeOf($newSecret)])->assertOk()->assertJsonCount(8, 'data.recoveryCodes');

    expect($user->fresh()->two_factor_secret)->toBe($newSecret);
    Notification::assertSentTo($user, TwoFactorNotification::class, fn ($notification) => $notification->event === 'replaced');
    $this->getJson('/admin/api/modules')->assertOk();
})->with([true, false]);

it('does not replace a two-factor authentication turned on since the QR code was shown', function () {
    $user = User::factory()->create();
    logInAs($user);
    $secret = $this->postJson('/admin/api/account/two-factor', ['current_password' => 'password'])->json('data.secret');

    // Turned on in another tab of the same session.
    $user->forceFill(User::factory()->withTwoFactor()->raw(['email' => $user->email, 'password' => $user->password]))->save();
    session()->put('adminphp.two_factor_passed', $user->id.'|'.$user->two_factor_enabled_at->getTimestamp());
    auth()->forgetGuards();

    $this->putJson('/admin/api/account/two-factor', ['code' => codeOf($secret)])->assertJsonValidationErrors(['expired']);
    expect($user->fresh()->two_factor_secret)->not->toBe($secret);
});

it('refuses the access tokens of a user who has not turned it on yet', function () {
    $user = User::factory()->create();
    $token = AccessToken::issue($user, 'Claude')['plainTextToken'];
    $callMcp = fn () => $this->postJson('/admin/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []], ['Authorization' => "Bearer {$token}"]);

    expect($callMcp()->assertForbidden()->json('message'))->toContain('two-factor');

    $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_enabled_at' => now()])->save();
    $callMcp()->assertOk();
});

it('warns that a token made on the command line does not work yet', function () {
    $user = User::factory()->create();

    $this->artisan('adminphp:token', ['email' => $user->email])->expectsOutputToContain('two-factor')->assertSuccessful();
});

it('does not count as having access to the admin from the site', function () {
    $canAccess = function (User $user): bool {
        $this->actingAs($user, 'adminphp');
        $request = request();
        $request->setLaravelSession(session()->driver());

        return app(AdminPhp::class)->canAccess($request);
    };

    expect($canAccess(User::factory()->create()))->toBeFalse();
    // Its session was opened without a code.
    expect($canAccess(User::factory()->withTwoFactor()->create()))->toBeFalse();

    config(['adminphp.two_factor.required' => false]);
    expect($canAccess(User::factory()->create()))->toBeTrue();
});
