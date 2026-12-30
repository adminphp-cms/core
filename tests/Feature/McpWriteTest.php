<?php

use AdminPhp\Actions\ManageEditLock;
use AdminPhp\AdminPhp;
use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Jobs\GenerateMediaVariantsJob;
use AdminPhp\Mcp\AdminPhpServer;
use AdminPhp\Mcp\MarkdownToRichText;
use AdminPhp\Mcp\Tools\CreateItemTool;
use AdminPhp\Mcp\Tools\GetSettingsTool;
use AdminPhp\Mcp\Tools\PublishItemTool;
use AdminPhp\Mcp\Tools\TrashItemTool;
use AdminPhp\Mcp\Tools\UnpublishItemTool;
use AdminPhp\Mcp\Tools\UpdateItemTool;
use AdminPhp\Mcp\Tools\UpdateSettingsTool;
use AdminPhp\Mcp\Tools\UploadMediaTool;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\Media;
use AdminPhp\Models\Revision;
use AdminPhp\Models\User;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\Event;
use AdminPhp\Tests\Fixtures\EventModule;
use AdminPhp\Tests\Fixtures\HomePageModule;
use AdminPhp\Tests\Fixtures\SiteSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * The bytes of a small JPEG image.
 */
function jpegBytes(): string
{
    $image = imagecreatetruecolor(4, 3);
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

it('turns Markdown into the rich text the editor stores, within its toolbar', function () {
    $converter = new MarkdownToRichText;

    expect($converter->convert("# Title\n\nSome **bold** and *italic* [link](https://example.com).\n\n- one\n- two\n\n> quoted\n\n---"))->toBe([
        'type' => 'doc',
        'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Title']]],
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Some '],
                ['type' => 'text', 'text' => 'bold', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => ' and '],
                ['type' => 'text', 'text' => 'italic', 'marks' => [['type' => 'italic']]],
                ['type' => 'text', 'text' => ' '],
                ['type' => 'text', 'text' => 'link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com']]]],
                ['type' => 'text', 'text' => '.'],
            ]],
            ['type' => 'bulletList', 'content' => [
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'one']]]]],
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'two']]]]],
            ]],
            ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'quoted']]]]],
            ['type' => 'horizontalRule'],
        ],
    ]);

    expect($converter->convert("### Small\n\n**bold** ~~gone~~", ['italic']))->toBe([
        'type' => 'doc',
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Small']]],
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'bold'],
                ['type' => 'text', 'text' => ' '],
                ['type' => 'text', 'text' => 'gone'],
            ]],
        ],
    ]);
});

it('creates an item as a draft, with its rich text written in Markdown', function () {
    actingAsAdmin();

    $response = AdminPhpServer::tool(CreateItemTool::class, [
        'module' => 'article',
        'values' => [
            'title' => ['fr' => 'Charpente', 'en' => 'Framework'],
            'content' => [['type' => 'text', 'content' => ['body' => ['fr' => 'Du **chêne** massif.']]]],
        ],
    ])->assertOk()->assertSee(['"fr":"Charpente"', '"en":"Framework"']);

    $article = Article::query()->sole();

    expect($article->status)->toBe(PublicationStatus::Draft)
        ->and($article->blocks()->sole()->content['body']['fr']['content'][0]['content'][1])
        ->toEqual(['type' => 'text', 'text' => 'chêne', 'marks' => [['type' => 'bold']]]);

    $response->assertSee($article->id);
});

it('returns the validation errors of the admin form', function () {
    actingAsAdmin();

    AdminPhpServer::tool(CreateItemTool::class, ['module' => 'article', 'values' => ['lead' => ['fr' => 'Sans titre']]])
        ->assertHasErrors(['Titre']);

    expect(Article::query()->count())->toBe(0);
});

it('creates the item of a singleton only once', function () {
    app(AdminPhp::class)->registerModules([HomePageModule::class]);
    actingAsAdmin();

    AdminPhpServer::tool(CreateItemTool::class, ['module' => 'home-page', 'values' => ['title' => ['fr' => 'Accueil']]])->assertOk();

    AdminPhpServer::tool(CreateItemTool::class, ['module' => 'home-page', 'values' => ['title' => ['fr' => 'Encore']]])
        ->assertHasErrors(['holds a single item, which exists already']);
});

it('saves the changes to a published item as its draft until they are published', function () {
    actingAsAdmin();
    $id = createArticleItem(['title' => ['fr' => 'Charpente']]);
    publishArticleItem($id);

    AdminPhpServer::tool(UpdateItemTool::class, ['module' => 'article', 'id' => $id, 'values' => ['title' => ['fr' => 'Charpente refaite']]])
        ->assertOk()
        ->assertSee('"title":{"fr":"Charpente refaite"');

    expect(Article::query()->find($id)->getTranslation('title', 'fr'))->toBe('Charpente');

    AdminPhpServer::tool(PublishItemTool::class, ['module' => 'article', 'id' => $id])->assertOk();

    expect(Article::query()->find($id)->getTranslation('title', 'fr'))->toBe('Charpente refaite');

    AdminPhpServer::tool(UnpublishItemTool::class, ['module' => 'article', 'id' => $id])->assertOk();

    expect(Article::query()->find($id)->status)->toBe(PublicationStatus::Draft);
});

it('changes a published item without revisions only once confirmed, as the site changes at once', function () {
    app(AdminPhp::class)->registerModules([EventModule::class]);
    actingAsAdmin();
    $event = Event::query()->forceCreate(['title' => 'Concert', 'status' => PublicationStatus::Draft]);
    $update = fn (string $title, array $arguments = []) => AdminPhpServer::tool(UpdateItemTool::class, ['module' => 'event', 'id' => $event->id, 'values' => ['title' => $title], ...$arguments]);

    $update('Concert du soir')->assertOk();
    $event->refresh()->forceFill(['status' => PublicationStatus::Published])->save();

    $update('Annulé')->assertHasErrors(['the changes would reach the site at once']);
    $update('Annulé', ['confirmLive' => false])->assertHasErrors(['confirmLive']);
    expect($event->refresh()->title)->toBe('Concert du soir');

    $update('Concert de nuit', ['confirmLive' => true])->assertOk();
    expect($event->refresh()->title)->toBe('Concert de nuit');
});

it('schedules a publication, and refuses an end before its start', function () {
    actingAsAdmin();
    $id = createArticleItem();

    AdminPhpServer::tool(PublishItemTool::class, ['module' => 'article', 'id' => $id, 'publishStartAt' => '2030-01-01T08:00:00Z', 'publishEndAt' => '2029-01-01T08:00:00Z'])
        ->assertHasErrors(['publish end at']);

    AdminPhpServer::tool(PublishItemTool::class, ['module' => 'article', 'id' => $id, 'publishStartAt' => '2030-01-01T08:00:00Z'])->assertOk();

    expect(Article::query()->find($id)->publish_start_at->year)->toBe(2030);
});

it('leaves alone an item someone is editing in the admin', function () {
    actingAsAdmin();
    $id = createArticleItem();
    app(ManageEditLock::class)->acquire(Article::query()->find($id), User::factory()->create(['name' => 'Léa']));

    AdminPhpServer::tool(UpdateItemTool::class, ['module' => 'article', 'id' => $id, 'values' => ['title' => ['fr' => 'Autre']]])
        ->assertHasErrors(['Léa is editing this item in the admin right now']);

    AdminPhpServer::tool(TrashItemTool::class, ['module' => 'article', 'id' => $id])->assertHasErrors(['Léa is editing']);
});

it('moves an item to the trash', function () {
    actingAsAdmin();
    $id = createArticleItem();

    AdminPhpServer::tool(TrashItemTool::class, ['module' => 'article', 'id' => $id])->assertOk()->assertSee('is in the trash');

    expect(Article::query()->find($id))->toBeNull()
        ->and(Article::withTrashed()->find($id))->not->toBeNull();
});

it('adds an image from a public URL to the media library', function () {
    Storage::fake('public');
    Queue::fake();
    actingAsAdmin();

    Http::fake(['93.184.215.14/*' => Http::response(jpegBytes(), 200, ['Content-Type' => 'image/jpeg'])]);

    AdminPhpServer::tool(UploadMediaTool::class, ['url' => 'https://93.184.215.14/photos/charpente.jpg'])
        ->assertOk()
        ->assertSee('"name":"charpente.jpg"');

    $media = Media::query()->sole();

    expect($media->width)->toBe(4)
        ->and($media->mime_type)->toBe('image/jpeg');
    Storage::disk('public')->assertExists($media->path);
    Queue::assertPushed(GenerateMediaVariantsJob::class);
});

it('says so when the disk refuses a file fetched from the web, and adds no media', function (bool $throws) {
    Storage::fake('public');
    Queue::fake();
    actingAsAdmin();
    refuseWrites($throws);

    Http::fake(['93.184.215.14/*' => Http::response(jpegBytes(), 200, ['Content-Type' => 'image/jpeg'])]);

    AdminPhpServer::tool(UploadMediaTool::class, ['url' => 'https://93.184.215.14/photos/charpente.jpg'])
        ->assertHasErrors(['The file could not be saved']);

    expect(Media::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['a silent disk' => false, 'a disk that throws' => true]);

it('refuses to fetch the private network, other schemes and files of other types', function (string $url, string $error) {
    Storage::fake('public');
    actingAsAdmin();

    Http::fake([
        '93.184.215.14/redirect' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        '93.184.215.14/page' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        '*' => Http::response(jpegBytes(), 200, ['Content-Type' => 'image/jpeg']),
    ]);

    AdminPhpServer::tool(UploadMediaTool::class, ['url' => $url])->assertHasErrors([$error]);

    expect(Media::query()->count())->toBe(0);
})->with([
    'loopback' => ['http://127.0.0.1/photo.jpg', 'private network'],
    'private range' => ['http://10.0.0.8/photo.jpg', 'private network'],
    'cloud metadata' => ['http://169.254.169.254/latest/meta-data', 'private network'],
    'IPv6 loopback' => ['http://[::1]/photo.jpg', 'private network'],
    'redirect to the private network' => ['http://93.184.215.14/redirect', 'private network'],
    'other scheme' => ['ftp://93.184.215.14/photo.jpg', 'url'],
    'a web page' => ['http://93.184.215.14/page', 'url'],
]);

it('refuses a file larger than the media library accepts', function () {
    Storage::fake('public');
    actingAsAdmin();
    config(['adminphp.media.max_size' => 1]);

    Http::fake(['*' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'image/jpeg'])]);

    AdminPhpServer::tool(UploadMediaTool::class, ['url' => 'http://93.184.215.14/huge.jpg'])
        ->assertHasErrors(['larger than the media library accepts']);
});

it('reads and changes the settings, for administrators only', function () {
    app(AdminPhp::class)->registerSettings(SiteSettings::class);
    actingAsAdmin();

    AdminPhpServer::tool(UpdateSettingsTool::class, ['values' => ['site_name' => 'Atelier Bois']])
        ->assertOk()
        ->assertSee('"site_name":"Atelier Bois"');

    AdminPhpServer::tool(GetSettingsTool::class)
        ->assertOk()
        ->assertSee('"name":"site_name"')
        ->assertSee('"site_name":"Atelier Bois"');

    test()->actingAs(User::factory()->editor()->create(), app(AdminPhp::class)->guardName());

    AdminPhpServer::tool(UpdateSettingsTool::class, ['values' => ['site_name' => 'Autre']])
        ->assertHasErrors(['Only an administrator can manage the settings']);
});

it('shows in the activity the access token a change was made with', function () {
    $user = User::factory()->create(['name' => 'Greg']);
    $token = AccessToken::issue($user, 'Claude', canWrite: true)['plainTextToken'];
    test()->actingAs($user, app(AdminPhp::class)->guardName());
    $id = createArticleItem();
    publishArticleItem($id);

    test()->postJson('/admin/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'update-item', 'arguments' => ['module' => 'article', 'id' => $id, 'values' => ['title' => ['fr' => 'Par Claude']]]],
    ], ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('result.isError', false);

    expect(Revision::query()->where('status', 'draft')->sole()->via)->toBe('Claude')
        ->and(app(AdminPhp::class)->via())->toBeNull();

    $this->getJson('/admin/api/activity')->assertOk()->assertJsonPath('data.0.via', 'Claude');

    $this->putJson("/admin/api/modules/article/items/{$id}", ['title' => ['fr' => 'Par Greg']])->assertOk();

    expect(Revision::query()->where('status', 'draft')->sole()->via)->toBeNull();
});
