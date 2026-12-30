<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);
});

function logInClaire(): void
{
    test()->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'secret-password'])->assertOk();
}

/**
 * Makes the change from another browser, then comes back to the session of this one.
 */
function fromAnotherBrowser(Closure $change): void
{
    $session = session()->all();
    session()->flush();
    auth()->forgetGuards();

    $change();

    session()->flush();
    session()->replace($session);
    auth()->forgetGuards();
}

it('closes the sessions open elsewhere when the password changes', function (Closure $change) {
    logInClaire();
    $this->getJson('/admin/api/modules')->assertOk();

    fromAnotherBrowser(fn () => $change($this));

    $this->getJson('/admin/api/modules')->assertUnauthorized();
    $this->assertGuest('adminphp');
})->with([
    'under My account' => fn ($test) => [
        logInClaire(),
        $test->putJson('/admin/api/account/password', ['current_password' => 'secret-password', 'password' => 'another-password', 'password_confirmation' => 'another-password'])->assertOk(),
    ],
    'after forgetting it' => fn ($test) => $test->postJson('/admin/api/password/reset', [
        'token' => app(AdminPhp::class)->passwordBroker()->createToken($test->user),
        'email' => 'claire@example.com',
        'password' => 'another-password',
        'password_confirmation' => 'another-password',
    ])->assertOk(),
]);

it('closes a session that did nothing since its login', function () {
    logInClaire();
    fromAnotherBrowser(fn () => $this->user->update(['password' => 'another-password']));

    $this->getJson('/admin/api/modules')->assertUnauthorized();
});

it('keeps the browser that changes the password logged in', function () {
    logInClaire();
    $this->putJson('/admin/api/account/password', ['current_password' => 'secret-password', 'password' => 'another-password', 'password_confirmation' => 'another-password'])->assertOk();
    auth()->forgetGuards();

    $this->getJson('/admin/api/modules')->assertOk();
});

it('keeps the sessions opened before this check existed, then watches them', function () {
    logInClaire();
    session()->forget('adminphp.password');
    auth()->forgetGuards();

    $this->getJson('/admin/api/modules')->assertOk();

    fromAnotherBrowser(fn () => $this->user->update(['password' => 'another-password']));
    $this->getJson('/admin/api/modules')->assertUnauthorized();
});

it('keeps the sessions open when only the profile changes', function () {
    logInClaire();
    fromAnotherBrowser(fn () => $this->user->update(['name' => 'Claire Dubois', 'email' => 'dubois@example.com']));

    $this->getJson('/admin/api/modules')->assertOk();
});

it('does not count a closed session as having access to the admin from the site', function () {
    logInClaire();
    fromAnotherBrowser(fn () => $this->user->update(['password' => 'another-password']));

    $request = request();
    $request->setLaravelSession(session()->driver());

    expect(app(AdminPhp::class)->canAccess($request))->toBeFalse();
});

it('leaves the "stay logged in" cookies alone when it closes an old session', function () {
    logInClaire();
    fromAnotherBrowser(fn () => $this->user->forceFill(['password' => 'another-password', 'remember_token' => 'of the other browser'])->save());

    $this->getJson('/admin/api/modules')->assertUnauthorized();

    expect($this->user->fresh()->getRememberToken())->toBe('of the other browser');
});
