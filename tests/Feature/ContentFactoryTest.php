<?php

use AdminPhp\AdminPhp;
use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Enums\Visibility;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\ArticleFactory;
use AdminPhp\Tests\Fixtures\Tag;
use AdminPhp\Tests\Fixtures\TagModule;
use Illuminate\Database\Eloquent\Model;

it('sets the publication state of a content', function () {
    $published = ArticleFactory::new()->published()->create();
    $unpublished = ArticleFactory::new()->published()->unpublished()->create();
    $scheduled = ArticleFactory::new()->scheduled()->create();
    $scheduledOn = ArticleFactory::new()->scheduled(now()->addYear())->create();

    expect($published->visibility())->toBe(Visibility::Live)
        ->and($published->published_at)->not->toBeNull()
        ->and($unpublished->status)->toBe(PublicationStatus::Draft)
        ->and($unpublished->published_at)->toBeNull()
        ->and($scheduled->visibility())->toBe(Visibility::Scheduled)
        ->and($scheduledOn->publish_start_at->isNextYear())->toBeTrue()
        ->and(Article::query()->published()->pluck('id')->all())->toBe([$published->id]);
});

it('keeps the publication date given to a published content', function () {
    $article = ArticleFactory::new()->published()->create(['published_at' => '2020-01-01 10:00:00']);
    $fromState = ArticleFactory::new()->state(['published_at' => '2020-01-01 10:00:00'])->published()->create();

    expect($article->published_at->year)->toBe(2020)
        ->and($fromState->published_at->year)->toBe(2020);
});

it('chooses contents in a Browser field, in their order', function () {
    app(AdminPhp::class)->registerModules([TagModule::class]);
    $tag = Tag::query()->forceCreate(['name' => 'Bois', 'slug' => 'bois']);
    $linked = ArticleFactory::new()->published()->create();

    $article = ArticleFactory::new()->withRelated('related_articles', [$tag, $linked])->create();
    $fromModel = ArticleFactory::new()->withRelated('related_articles', $linked)->create();
    $fromFactory = ArticleFactory::new()->withRelated('related_articles', ArticleFactory::new()->published()->count(2))->create();

    expect($article->related('related_articles')->modelKeys())->toBe([$tag->id, $linked->id])
        ->and($article->relatedItems()->pluck('position')->all())->toBe([0, 1])
        ->and($article->relatedItems()->pluck('related_type')->all())->toBe(['tag', 'article'])
        ->and($fromModel->related('related_articles')->modelKeys())->toBe([$linked->id])
        ->and($fromFactory->related('related_articles'))->toHaveCount(2);
});

it('fills the blocks of a content, their rich text written in Markdown', function () {
    $linked = ArticleFactory::new()->published()->create();

    $article = Model::withoutEvents(fn () => ArticleFactory::new()->withBlocks([
        ['type' => 'text', 'content' => ['body' => '## Le lieu']],
        ['type' => 'quote', 'content' => ['quote' => ['en' => 'Hello'], 'author' => 'Ana']],
        ['type' => 'links', 'content' => ['articles' => [$linked], 'links' => [['label' => 'Site', 'url' => '/']]]],
    ])->create());

    $blocks = $article->blocks()->get();

    expect($blocks->pluck('type')->all())->toBe(['text', 'quote', 'links'])
        ->and($blocks->pluck('editor_name')->unique()->all())->toBe(['content'])
        ->and($blocks[0]->content)->toEqual(['body' => ['fr' => ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Le lieu']]],
        ]]]])
        ->and($blocks[1]->schema_version)->toBe(2)
        ->and($blocks[1]->content)->toEqual(['quote' => ['en' => 'Hello'], 'author' => 'Ana'])
        ->and($blocks[2]->related('articles')->modelKeys())->toBe([$linked->id])
        ->and($blocks[2]->content['links'][0]['label'])->toBe(['fr' => 'Site']);
});

it('names what a factory cannot find in the module', function (Closure $build, string $message) {
    expect($build)->toThrow($message);
})->with([
    'field' => [fn () => ArticleFactory::new()->withRelated('spots', []), 'Module [article] has no Browser field [spots].'],
    'kind of field' => [fn () => ArticleFactory::new()->withBlocks([], 'title'), 'Module [article] has no Blocks field [title].'],
    'block' => [fn () => ArticleFactory::new()->withBlocks([['type' => 'video']]), 'The field [content] of the module [article] does not offer the block [video]. Available: text, quote, image, links.'],
    'module' => [fn () => (new class extends ArticleFactory
    {
        protected $model = Tag::class;
    })->withBlocks([]), 'No module of the admin manages the model ['.Tag::class.']'],
]);
