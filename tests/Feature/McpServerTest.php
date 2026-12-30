<?php

use AdminPhp\AdminPhp;
use AdminPhp\Mcp\AdminPhpServer;
use AdminPhp\Mcp\Tools\DescribeModuleTool;
use AdminPhp\Mcp\Tools\GetItemTool;
use AdminPhp\Mcp\Tools\GetMediaTool;
use AdminPhp\Mcp\Tools\ListItemsTool;
use AdminPhp\Mcp\Tools\ListModulesTool;
use AdminPhp\Mcp\Tools\SearchMediaTool;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\Media;
use AdminPhp\Models\User;
use AdminPhp\Tests\Fixtures\HomePageModule;
use Illuminate\Testing\TestResponse;

/**
 * Sends a JSON-RPC request to the MCP server of the admin.
 *
 * @param  array<string, string>  $headers
 */
function mcpRequest(?string $token, array $headers = []): TestResponse
{
    return test()->postJson('/admin/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1.0']],
    ], [...($token !== null ? ['Authorization' => "Bearer {$token}"] : []), ...$headers]);
}

function mcpMedia(string $name = 'facade.jpg'): Media
{
    return Media::query()->create([
        'disk' => 'public',
        'path' => 'adminphp/'.Str::random(10).'.jpg',
        'name' => $name,
        'mime_type' => 'image/jpeg',
        'size' => 8,
        'width' => 1200,
        'height' => 800,
    ]);
}

it('serves the MCP server to the holder of an access token', function () {
    $user = User::factory()->create();
    ['accessToken' => $accessToken, 'plainTextToken' => $token] = AccessToken::issue($user, 'Claude');

    mcpRequest($token)->assertOk()->assertJsonPath('result.serverInfo.name', 'AdminPHP');

    expect($accessToken->fresh()->last_used_at)->not->toBeNull()
        ->and($accessToken->fresh()->token)->toBe(hash('sha256', $token))
        ->and($token)->toStartWith('adminphp_');
});

it('refuses a request without a valid token, or from a deactivated user', function (?Closure $token) {
    $response = mcpRequest($token?->__invoke())->assertUnauthorized();

    expect($response->headers->get('WWW-Authenticate'))->toStartWith('Bearer');
})->with([
    'no token' => [null],
    'unknown token' => [fn () => 'adminphp_unknown'],
    'expired token' => [function () {
        $token = AccessToken::issue(User::factory()->create(), 'Claude', days: 30)['plainTextToken'];
        test()->travel(31)->days();

        return $token;
    }],
    'token without an expiry date' => [function () {
        ['accessToken' => $accessToken, 'plainTextToken' => $token] = AccessToken::issue(User::factory()->create(), 'Claude');
        $accessToken->update(['expires_at' => null]);

        return $token;
    }],
    'token of a deactivated user' => [function () {
        $user = User::factory()->create();
        $token = AccessToken::issue($user, 'Claude')['plainTextToken'];
        $user->deactivate();

        return $token;
    }],
]);

it('applies the authorization of the admin to the MCP server', function () {
    app(AdminPhp::class)->auth(fn (): bool => false);

    mcpRequest(AccessToken::issue(User::factory()->create(), 'Claude')['plainTextToken'])->assertForbidden();
});

it('makes and revokes tokens from the command line', function () {
    $user = User::factory()->create(['email' => 'chef@example.com']);

    $this->artisan('adminphp:token', ['email' => 'chef@example.com', '--name' => 'Claude'])
        ->expectsOutputToContain('Copy it now')
        ->expectsOutputToContain('/admin/mcp')
        ->assertSuccessful();

    expect($user->accessTokens()->sole())
        ->can_write->toBeFalse()
        ->expires_at->isSameDay(now()->addDays(90))->toBeTrue();

    $this->artisan('adminphp:token', ['email' => 'chef@example.com', '--name' => 'Claude', '--days' => 30, '--write' => true])->assertSuccessful();
    expect($user->accessTokens()->where('can_write', true)->sole()->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();

    $this->artisan('adminphp:token', ['email' => 'chef@example.com', '--days' => 0])->assertFailed();

    AccessToken::issue($user, 'Cursor');

    $this->artisan('adminphp:token', ['email' => 'chef@example.com', '--name' => 'Claude', '--revoke' => true])->assertSuccessful();
    expect($user->accessTokens()->pluck('name')->all())->toBe(['Cursor']);

    $this->artisan('adminphp:token', ['email' => 'chef@example.com', '--revoke' => true])->assertSuccessful();
    expect($user->accessTokens()->count())->toBe(0);

    $this->artisan('adminphp:token', ['email' => 'nobody@example.com'])->assertFailed();
});

it('lists the modules with the locales of the content', function () {
    app(AdminPhp::class)->registerModules([HomePageModule::class]);
    actingAsAdmin();
    createArticleItem();

    AdminPhpServer::tool(ListModulesTool::class)
        ->assertOk()
        ->assertSee('"defaultLocale":"fr"')
        ->assertSee('"name":"article","title":"Articles"')
        ->assertSee('"count":1,"publishable":true,"revisions":true')
        ->assertSee('"name":"home-page"')
        ->assertSee('"singleton":true,"singletonId":"');
});

it('describes the fields of a module, and names the modules when it does not exist', function () {
    AdminPhpServer::tool(DescribeModuleTool::class, ['module' => 'article'])
        ->assertOk()
        ->assertSee('"name":"title","type":"text","label":"Titre","translatable":true,"required":true')
        ->assertSee('"locales":["fr","en"]');

    AdminPhpServer::tool(DescribeModuleTool::class, ['module' => 'recipe'])
        ->assertHasErrors(['There is no module named [recipe]. Modules: article.']);
});

it('lists, searches and pages the items of a module', function () {
    actingAsAdmin();
    createArticleItem(['title' => ['fr' => 'Charpente']]);
    createArticleItem(['title' => ['fr' => 'Toiture']]);

    AdminPhpServer::tool(ListItemsTool::class, ['module' => 'article', 'search' => 'Charp'])
        ->assertOk()
        ->assertSee('"title":"Charpente"')
        ->assertDontSee('Toiture')
        ->assertSee('"total":1');

    AdminPhpServer::tool(ListItemsTool::class, ['module' => 'article', 'view' => 'sideways'])->assertHasErrors();
});

it('gets an item as edited, with its pending draft', function () {
    actingAsAdmin();
    $id = createArticleItem(['title' => ['fr' => 'Charpente']]);
    publishArticleItem($id);
    $this->putJson("/admin/api/modules/article/items/{$id}", ['title' => ['fr' => 'Charpente refaite']])->assertOk();

    AdminPhpServer::tool(GetItemTool::class, ['module' => 'article', 'id' => $id])
        ->assertOk()
        ->assertSee('"title":{"fr":"Charpente refaite"}')
        ->assertSee('"status":"published"')
        ->assertSee('"hasDraft":true');

    AdminPhpServer::tool(GetItemTool::class, ['module' => 'article', 'id' => 'missing'])
        ->assertHasErrors(['The module [article] has no item with the id [missing].']);
});

it('searches the media library and tells where a media is used', function () {
    actingAsAdmin();
    $facade = mcpMedia('facade.jpg');
    mcpMedia('plan.jpg');
    createArticleItem(['cover' => $facade->id]);

    AdminPhpServer::tool(SearchMediaTool::class, ['search' => 'facade'])
        ->assertOk()
        ->assertSee('"name":"facade.jpg"')
        ->assertDontSee('plan.jpg');

    AdminPhpServer::tool(GetMediaTool::class, ['id' => $facade->id])
        ->assertOk()
        ->assertSee('"usageCount":1')
        ->assertSee('"title":"Version 1"');

    AdminPhpServer::tool(GetMediaTool::class, ['id' => 'missing'])->assertHasErrors(['There is no media with the id [missing].']);
});
