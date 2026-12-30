<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\Event;
use AdminPhp\Tests\Fixtures\EventModule;
use AdminPhp\Tests\Fixtures\HomePageModule;
use AdminPhp\Tests\Fixtures\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;

/**
 * An article already saved, as the site reads it.
 */
function savedArticle(): Article
{
    $article = new Article;
    $article->setTranslation('title', 'fr', 'Un article');
    $article->save();

    return $article;
}

function renderEditLink(?Model $item, string $template = '<x-adminphp::edit-link :item="$item" />'): string
{
    return trim(Blade::render($template, ['item' => $item]));
}

beforeEach(function () {
    $this->morphMap = Relation::morphMap();
});

afterEach(function () {
    // Kept in static properties, from one test to the next.
    Relation::morphMap($this->morphMap, merge: false);
    Relation::requireMorphMap(false);
});

it('gives the address of the form of an item', function () {
    $article = savedArticle();

    expect(app(AdminPhp::class)->editUrl($article))->toBe(url("/admin/article/{$article->getKey()}"));
});

it('gives the address of a module the application knows under another morph alias', function () {
    app(AdminPhp::class)->registerModules([EventModule::class]);
    Relation::morphMap(['happening' => Event::class]);

    $event = (new Event)->forceFill(['id' => '01hzevent']);
    $event->exists = true;

    expect($event->getMorphClass())->toBe('happening')
        ->and(app(AdminPhp::class)->editUrl($event))->toBe(url('/admin/event/01hzevent'));
});

it('gives no address without a module or before the item is saved', function () {
    $tag = (new Tag)->forceFill(['id' => '01hztag']);
    $tag->exists = true;

    expect(app(AdminPhp::class)->editUrl($tag))->toBeNull()
        ->and(app(AdminPhp::class)->editUrl(new Article))->toBeNull();
});

it('gives no address to a model outside the morph map the application enforces', function () {
    Relation::morphMap([], merge: false);
    Relation::requireMorphMap();

    expect(app(AdminPhp::class)->editUrl(new Tag))->toBeNull();
});

it('gives the address of a singleton, also before it is first saved', function () {
    app(AdminPhp::class)->registerModules([HomePageModule::class]);

    expect(app(AdminPhp::class)->editUrl(new Article))->toBe(url('/admin/home-page'));

    $homePage = savedArticle();

    expect(app(AdminPhp::class)->editUrl($homePage))->toBe(url("/admin/home-page/{$homePage->getKey()}"));
});

it('shows a bare link to an admin user', function () {
    actingAsAdmin();
    $article = savedArticle();

    expect(renderEditLink($article))->toBe('<a href="'.url("/admin/article/{$article->getKey()}").'" >Edit in the admin</a>');
});

it('speaks the language of the admin', function () {
    config(['adminphp.locale' => 'fr']);
    actingAsAdmin();

    expect(renderEditLink(savedArticle()))->toContain('>Modifier dans l’admin</a>');
});

it('takes the attributes and the content of the site', function () {
    actingAsAdmin();

    expect(renderEditLink(savedArticle(), '<x-adminphp::edit-link :item="$item" class="button" target="_blank"><b>Éditer</b></x-adminphp::edit-link>'))
        ->toContain('class="button"')
        ->toContain('target="_blank"')
        ->toContain('<b>Éditer</b></a>')
        ->not->toContain('Edit in the admin');
});

it('shows nothing to a visitor, nor to a user of the site', function () {
    $article = savedArticle();
    app(AdminPhp::class)->auth(fn (): bool => throw new RuntimeException('Only called for a logged in user.'));

    expect(renderEditLink($article))->toBe('');

    $this->actingAs(User::factory()->create(), 'web');

    expect(renderEditLink($article))->toBe('');
});

it('shows nothing without an item to edit', function () {
    actingAsAdmin();

    $tag = (new Tag)->forceFill(['id' => '01hztag']);
    $tag->exists = true;

    expect(renderEditLink($tag))->toBe('')
        ->and(renderEditLink(new Article))->toBe('')
        ->and(renderEditLink(null))->toBe('');
});

it('shows nothing to a deactivated user, who stays logged in until the admin is opened', function () {
    actingAsAdmin()->forceFill(['deactivated_at' => now()])->save();

    expect(renderEditLink(savedArticle()))->toBe('')
        ->and(app(AdminPhp::class)->guard()->check())->toBeTrue();
});

it('follows the access control of the admin', function () {
    actingAsAdmin();
    $article = savedArticle();

    app(AdminPhp::class)->auth(fn (Request $request): bool => $request->ip() === '10.0.0.1');
    expect(renderEditLink($article))->toBe('');

    app(AdminPhp::class)->auth(fn (Request $request): bool => $request->ip() === '127.0.0.1');
    expect(renderEditLink($article))->toContain('<a href=');
});

it('uses the configured guard', function () {
    config(['adminphp.guard' => 'staff', 'auth.guards.staff' => ['driver' => 'session', 'provider' => 'adminphp_users']]);
    $article = savedArticle();

    $this->actingAs(User::factory()->create(), 'adminphp');
    expect(renderEditLink($article))->toBe('');

    $this->actingAs(User::factory()->create(), 'staff');
    expect(renderEditLink($article))->toContain('<a href=');
});
