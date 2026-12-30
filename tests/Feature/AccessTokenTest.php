<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use AdminPhp\Tests\Fixtures\Article;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * Sends a JSON-RPC request to the MCP server with an access token.
 *
 * @param  array<string, mixed>  $params
 */
function mcpCall(string $token, string $method, array $params = []): TestResponse
{
    return test()->postJson('/admin/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], ['Authorization' => "Bearer {$token}"]);
}

it('makes an access token shown once, then lists it without the token', function () {
    $user = actingAsAdmin();

    $response = $this->postJson('/admin/api/account/tokens', ['name' => ' Claude Code ', 'days' => 30, 'canWrite' => false])
        ->assertCreated()
        ->assertJsonPath('data.accessToken.name', 'Claude Code')
        ->assertJsonPath('data.accessToken.canWrite', false);
    $token = $response->json('data.plainTextToken');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(AccessToken::findByPlainText($token)?->user_id)->toBe($user->id)
        ->and($user->accessTokens()->sole()->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();

    $list = $this->getJson('/admin/api/account/tokens')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.isExpired', false);

    expect($list->getContent())->not->toContain($token)->not->toContain(AccessToken::hash($token));
});

it('refuses a token without a name or with another lifetime', function () {
    actingAsAdmin();

    $this->postJson('/admin/api/account/tokens', ['name' => ' ', 'days' => 0, 'canWrite' => false])
        ->assertJsonValidationErrors(['name', 'days']);

    expect(AccessToken::query()->count())->toBe(0);
});

it('lists and revokes only the tokens of the logged in user', function () {
    $user = actingAsAdmin();
    $own = AccessToken::issue($user, 'Mine')['accessToken'];
    $other = AccessToken::issue(User::factory()->create(), 'Theirs')['accessToken'];

    $this->getJson('/admin/api/account/tokens')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    $this->deleteJson("/admin/api/account/tokens/{$other->id}")->assertNotFound();
    $this->deleteJson("/admin/api/account/tokens/{$own->id}")->assertNoContent();

    expect(AccessToken::query()->pluck('id')->all())->toBe([$other->id]);
});

it('neither lists nor runs the writing tools for a read-only token', function () {
    $token = AccessToken::issue(User::factory()->create(), 'Claude')['plainTextToken'];

    expect(array_column(mcpCall($token, 'tools/list')->json('result.tools'), 'name'))
        ->toEqualCanonicalizing(['list-modules', 'describe-module', 'list-items', 'get-item', 'search-media', 'get-media', 'get-settings']);

    mcpCall($token, 'tools/call', ['name' => 'create-item', 'arguments' => ['module' => 'article', 'values' => ['title' => ['fr' => 'Non']]]])
        ->assertBadRequest()
        ->assertJsonPath('error.message', 'Tool [create-item] not found.');

    expect(Article::query()->count())->toBe(0)
        ->and(app(AdminPhp::class)->isReadOnly())->toBeFalse();
});

it('offers and runs the writing tools for a token with writing', function () {
    $token = AccessToken::issue(User::factory()->create(), 'Claude', canWrite: true)['plainTextToken'];

    expect(array_column(mcpCall($token, 'tools/list')->json('result.tools'), 'name'))->toContain('create-item', 'publish-item', 'update-settings');

    mcpCall($token, 'tools/call', ['name' => 'create-item', 'arguments' => ['module' => 'article', 'values' => ['title' => ['fr' => 'Oui']]]])
        ->assertJsonPath('result.isError', false);

    expect(Article::query()->count())->toBe(1);
});

it('deletes the tokens that never expired when an older install is updated', function () {
    $user = User::factory()->create();
    Schema::drop('adminphp_access_tokens');
    Schema::create('adminphp_access_tokens', function (Blueprint $table) {
        $table->ulid('id')->primary();
        $table->ulid('user_id');
        $table->string('name');
        $table->string('token', 64)->unique();
        $table->timestamp('last_used_at')->nullable();
        $table->timestamps();
    });
    DB::table('adminphp_access_tokens')->insert(['id' => (string) Str::ulid(), 'user_id' => $user->id, 'name' => 'Old', 'token' => AccessToken::hash('adminphp_old')]);
    $migration = require __DIR__.'/../../database/migrations/add_expiry_to_adminphp_access_tokens_table.php';

    $migration->up();
    expect(AccessToken::query()->count())->toBe(0);

    $token = AccessToken::issue($user, 'New')['plainTextToken'];
    $migration->up();
    expect(AccessToken::findByPlainText($token))->not->toBeNull();
});
