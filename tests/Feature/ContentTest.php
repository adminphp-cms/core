<?php

use AdminPhp\AdminPhp;
use AdminPhp\Content;
use AdminPhp\Enums\Visibility;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\ArticleModule;
use AdminPhp\Tests\Fixtures\Event;
use AdminPhp\Tests\Fixtures\EventModule;
use AdminPhp\Tests\Fixtures\HomePageModule;
use AdminPhp\Tests\Fixtures\MenuLink;
use AdminPhp\Tests\Fixtures\MenuLinkModule;
use AdminPhp\Tests\Fixtures\Page;
use AdminPhp\Tests\Fixtures\PageModule;
use AdminPhp\Tests\Fixtures\TagModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    app(AdminPhp::class)->registerModules([PageModule::class, MenuLinkModule::class, EventModule::class, TagModule::class]);
});

it('creates a content offline, then publishes another, without model events', function () {
    [$draft, $published] = Model::withoutEvents(fn () => [
        Content::in(ArticleModule::class)->create(['title' => 'Brouillon']),
        Content::in(ArticleModule::class)->publish([
            'title' => ['fr' => 'Le lieu', 'en' => 'The place'],
            'content' => [['type' => 'text', 'content' => ['body' => 'Un **super** kebab']]],
        ]),
    ]);

    expect($draft->fresh()->visibility())->toBe(Visibility::Draft)
        ->and($draft->getTranslations('title'))->toBe(['fr' => 'Brouillon'])
        ->and($published->fresh()->visibility())->toBe(Visibility::Live)
        ->and($published->getTranslations('slug'))->toBe(['fr' => 'le-lieu', 'en' => 'the-place'])
        ->and($published->blocks()->first()->richText('body', 'fr')->toHtml())->toContain('<strong>super</strong>')
        ->and($published->revisions()->count())->toBe(1);
});

it('publishes a content for a given period', function () {
    $event = Content::in(EventModule::class)->publish(['title' => 'Fête'], startAt: now()->addDay(), endAt: now()->addWeek());

    expect($event->visibility())->toBe(Visibility::Scheduled)
        ->and($event->publish_end_at->isFuture())->toBeTrue();
});

it('takes models for the contents of a Browser field', function () {
    $article = Content::in(ArticleModule::class)->publish(['title' => 'Le lieu']);

    $single = Content::in(MenuLinkModule::class)->create(['title' => 'Lien', 'target' => $article]);
    $several = Content::in(ArticleModule::class)->create(['title' => 'Suite', 'related_articles' => Article::query()->whereKey($article)->get()]);

    expect($single->related('target')->modelKeys())->toBe([$article->id])
        ->and($several->related('related_articles')->modelKeys())->toBe([$article->id]);
});

it('keeps the validation of the module, and saves nothing that is refused', function () {
    expect(fn () => Content::in(EventModule::class)->publish([]))->toThrow(ValidationException::class)
        ->and(fn () => Content::in(ArticleModule::class)->create(['title' => 'x', 'content' => [['type' => 'video']]]))->toThrow(ValidationException::class)
        ->and(fn () => Content::in(TagModule::class)->publish(['name' => 'Bois']))->toThrow(LogicException::class, 'not publishable')
        ->and(Event::query()->count() + Article::query()->count())->toBe(0)
        ->and((new TagModule)->modelClass()::query()->count())->toBe(0);
});

it('makes a content once, recognised by one of its fields', function () {
    $make = fn (array $values) => Content::in(ArticleModule::class)->once('slug')->publish(['title' => 'À propos', ...$values]);

    $article = $make(['slug' => 'a-propos']);
    $article->replaceTranslations('title', ['fr' => 'Changé'])->save();

    // The address is compared as it is stored.
    expect($make(['slug' => 'À propos'])->id)->toBe($article->id)
        ->and($article->fresh()->getTranslation('title', 'fr'))->toBe('Changé');

    $article->delete();

    expect($make(['slug' => 'a-propos'])->trashed())->toBeTrue()
        ->and(Article::withTrashed()->count())->toBe(1)
        ->and($make(['slug' => 'contact'])->id)->not->toBe($article->id);

    $tag = Content::in(TagModule::class)->once('name')->create(['name' => 'Bois']);

    expect(Content::in(TagModule::class)->once('name')->create(['name' => 'Bois'])->id)->toBe($tag->id);
});

it('refuses a once() that cannot recognise a content', function () {
    expect(fn () => Content::in(ArticleModule::class)->once('adress'))->toThrow(InvalidArgumentException::class, 'has no field [adress]')
        ->and(fn () => Content::in(ArticleModule::class)->once())->toThrow(LogicException::class)
        ->and(fn () => Content::in(ArticleModule::class)->once('slug')->create(['title' => 'x']))->toThrow(InvalidArgumentException::class, 'needs a value')
        ->and(fn () => Content::in(ArticleModule::class)->once('content')->create(['title' => 'x', 'content' => []]))->toThrow(InvalidArgumentException::class, 'needs a value')
        ->and(Article::query()->count())->toBe(0);
});

it('makes the content of a singleton only once', function () {
    app(AdminPhp::class)->registerModules([HomePageModule::class]);

    $home = Content::in(HomePageModule::class)->publish(['title' => 'Accueil']);

    expect(Content::in(HomePageModule::class)->once()->publish(['title' => 'Autre'])->id)->toBe($home->id)
        ->and(fn () => Content::in(HomePageModule::class)->publish(['title' => 'Autre']))->toThrow(LogicException::class, 'once()')
        ->and(Article::query()->count())->toBe(1);
});

it('needs a module declared in the admin', function () {
    Content::in(HomePageModule::class);
})->throws(InvalidArgumentException::class, 'is not registered');

it('places a new content last among its siblings, even without model events', function () {
    $first = Content::in(PageModule::class)->create(['title' => 'A']);

    [$second, $child, $nextChild, $given] = Model::withoutEvents(fn () => [
        Content::in(PageModule::class)->create(['title' => 'B']),
        Page::query()->forceCreate(['title' => 'B1', 'parent_id' => $first->id]),
        Page::query()->forceCreate(['title' => 'B2', 'parent_id' => $first->id]),
        Page::query()->forceCreate(['title' => 'C', 'position' => 9]),
    ]);

    expect([$first->position, $second->fresh()->position, $child->fresh()->position, $nextChild->fresh()->position, $given->fresh()->position])
        ->toBe([1, 2, 1, 2, 9])
        ->and((new MenuLink)->forceFill(['title' => 'M'])->saveQuietly())->toBeTrue()
        ->and(MenuLink::query()->value('position'))->toBe(1);
});
