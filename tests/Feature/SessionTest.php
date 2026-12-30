<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    RateLimiter::clear('adminphp-login|claire@example.com|127.0.0.1');
});

it('rejects guests from the admin API', function () {
    $this->getJson('/admin/api/modules')->assertUnauthorized();
    $this->getJson('/admin/api/session')->assertUnauthorized();
});

it('logs an admin user in and out', function () {
    $user = User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);

    $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'secret-password'])
        ->assertOk()
        ->assertJsonPath('data.email', 'claire@example.com')
        ->assertJsonStructure(['csrfToken']);

    $this->assertAuthenticatedAs($user, 'adminphp');
    expect($user->fresh()->last_login_at)->not->toBeNull();

    $this->getJson('/admin/api/session')->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.version', AdminPhp::version());

    $this->deleteJson('/admin/api/session')->assertOk();

    $this->assertGuest('adminphp');
});

it('refuses wrong credentials', function () {
    User::factory()->create(['email' => 'claire@example.com']);

    $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest('adminphp');
});

it('throttles repeated failed logins', function () {
    User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'wrong-password']);
    }

    $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'secret-password'])
        ->assertTooManyRequests()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest('adminphp');
});

it('explains a refused login in the language of the admin, whatever the one of the site', function (string $locale, string $failed, string $throttled) {
    config(['adminphp.locale' => $locale]);
    $this->freezeTime();
    User::factory()->create(['email' => 'claire@example.com']);
    $attempt = fn () => $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $attempt()->assertUnprocessable()->assertJsonPath('errors.email.0', $failed);
    }

    $attempt()->assertTooManyRequests()->assertJsonPath('errors.email.0', $throttled);

    $this->travel(59)->seconds();

    expect($attempt()->assertTooManyRequests()->json('errors.email.0'))->toContain('1 second')->not->toContain('1 seconds', '1 secondes');
})->with([
    'French' => ['fr', 'Cet email et ce mot de passe ne correspondent à aucun compte.', 'Trop de tentatives de connexion. Réessayez dans 60 secondes.'],
    'English' => ['en', 'This email and password do not match any account.', 'Too many login attempts. Try again in 60 seconds.'],
]);

it('keeps site users out of the admin', function () {
    $this->actingAs(User::factory()->create(), 'web');

    $this->getJson('/admin/api/modules')->assertUnauthorized();
});

it('lets the application restrict logged in admin users further', function () {
    actingAsAdmin();
    app(AdminPhp::class)->auth(fn ($request) => $request->ip() === '10.0.0.1');

    $this->getJson('/admin/api/modules')->assertForbidden();
});

it('keeps the id of the admin user out of the sessions table, made for the users of the site', function () {
    Schema::create('sessions', function (Blueprint $table) {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity');
    });
    config(['session.driver' => 'database']);
    User::factory()->create(['email' => 'claire@example.com', 'password' => 'secret-password']);

    $this->postJson('/admin/api/session', ['email' => 'claire@example.com', 'password' => 'secret-password'])->assertOk();
    $this->getJson('/admin/api/modules')->assertOk();

    expect(DB::table('sessions')->count())->toBeGreaterThan(0)
        ->and(DB::table('sessions')->whereNotNull('user_id')->count())->toBe(0)
        ->and(auth()->getDefaultDriver())->toBe('web');
});

it('gives guests a CSRF token, for a page open longer than its session', function () {
    $token = $this->getJson('/admin/api/session/token')->assertOk()->json('csrfToken');

    expect($token)->toBeString()->toBe(session()->token());
});
