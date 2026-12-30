<?php

use AdminPhp\Actions\BuildPreview;
use AdminPhp\AdminPhp;
use AdminPhp\Models\Media;
use AdminPhp\Models\Related;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\ArticleModule;
use AdminPhp\Tests\Fixtures\Tag;
use AdminPhp\Tests\Fixtures\TagModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(AdminPhp::class)->registerModules([TagModule::class]);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function publishedArticle(string $title, array $attributes = []): Article
{
    return Article::query()->forceCreate(['title' => ['fr' => $title], 'status' => 'published', ...$attributes]);
}

/**
 * Stores the choices of the "related_articles" field of an article, in their order.
 */
function chooseRelated(Article $article, Model ...$contents): Article
{
    foreach ($contents as $position => $content) {
        $article->relatedItems()->create([
            'browser_name' => 'related_articles',
            'related_type' => $content->getMorphClass(),
            'related_id' => $content->getKey(),
            'position' => $position,
        ]);
    }

    return $article;
}

/**
 * @param  array<int, Model>  $contents
 */
function previewRelated(array $contents, ?Article $item = null): Article
{
    return app(BuildPreview::class)->handle(new ArticleModule, [
        'title' => ['fr' => 'Aperçu'],
        'related_articles' => array_map(fn (Model $content): array => ['type' => $content->getMorphClass(), 'id' => $content->getKey()], $contents),
    ], $item);
}

it('gives the published contents of the model chosen in a field, in their order', function () {
    [$first, $second] = [publishedArticle('Premier'), publishedArticle('Second')];
    $draft = publishedArticle('Brouillon', ['status' => 'draft']);
    $tag = Tag::query()->forceCreate(['name' => 'Bois']);
    $article = chooseRelated(publishedArticle('Article'), $second, $tag, $draft, $first);
    $article->relatedItems()->create(['browser_name' => 'other', 'related_type' => 'article', 'related_id' => $first->id, 'position' => 0]);

    expect($article->linkedArticles->modelKeys())->toBe([$second->id, $first->id])
        ->and($article->allLinkedArticles->modelKeys())->toBe([$second->id, $draft->id, $first->id])
        ->and($article->linkedTags->modelKeys())->toBe([$tag->id])
        ->and($article->linkedArticles()->count())->toBe(2);
});

it('eager loads the chosen contents of a list in one query', function () {
    [$first, $second] = [publishedArticle('Premier'), publishedArticle('Second')];
    $one = chooseRelated(publishedArticle('Un'), $second, $first);
    $two = chooseRelated(publishedArticle('Deux'), $first, $second);

    DB::enableQueryLog();
    $articles = Article::query()->with('linkedArticles')->whereKey([$one->id, $two->id])->get()->keyBy('id');

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and($articles[$one->id]->linkedArticles->modelKeys())->toBe([$second->id, $first->id])
        ->and($articles[$two->id]->linkedArticles->modelKeys())->toBe([$first->id, $second->id]);
});

it('queries the contents by the ones they are linked to, each with its own publication window', function () {
    $live = publishedArticle('En ligne');
    $over = publishedArticle('Terminé', ['publish_end_at' => now()->subDay()]);
    $linkedToOver = chooseRelated(publishedArticle('Lié au terminé'), $over);
    $linkedToLive = chooseRelated(publishedArticle('Lié au contenu en ligne', ['publish_end_at' => now()->subDay()]), $live);

    expect(Article::query()->whereHas('linkedArticles')->pluck('id')->all())->toBe([$linkedToLive->id])
        ->and(Article::query()->whereHas('allLinkedArticles', fn ($query) => $query->whereKey($over->id))->pluck('id')->all())->toBe([$linkedToOver->id])
        ->and(Article::query()->withCount('linkedArticles')->find($linkedToLive->id)->linked_articles_count)->toBe(1);
});

it('shows the unsaved choices in the preview of an item, however the view reads them', function () {
    [$stored, $chosen] = [publishedArticle('Enregistré'), publishedArticle('Choisi')];
    $draft = publishedArticle('Brouillon', ['status' => 'draft']);
    $article = chooseRelated(publishedArticle('Article'), $stored);

    expect(previewRelated([$chosen, $draft, $stored], $article)->linkedArticles->modelKeys())->toBe([$chosen->id, $stored->id])
        ->and(previewRelated([$chosen], $article)->load('linkedArticles.coverMedia')->linkedArticles->modelKeys())->toBe([$chosen->id])
        ->and(previewRelated([$chosen, $stored], $article)->linkedArticles()->whereKey($stored->id)->get()->modelKeys())->toBe([$stored->id])
        ->and(previewRelated([], $article)->linkedArticles)->toBeEmpty()
        ->and($article->fresh()->linkedArticles->modelKeys())->toBe([$stored->id])
        ->and(Related::query()->count())->toBe(1);
});

it('eager loads previewed and stored choices together', function () {
    [$stored, $chosen] = [publishedArticle('Enregistré'), publishedArticle('Choisi')];
    $article = chooseRelated(publishedArticle('Article'), $stored);
    $other = chooseRelated(publishedArticle('Autre'), $stored);
    $preview = previewRelated([$chosen], $article);

    $article->newCollection([$preview, $other])->load('linkedArticles');

    expect($preview->linkedArticles->modelKeys())->toBe([$chosen->id])
        ->and($other->linkedArticles->modelKeys())->toBe([$stored->id]);
});

it('shows the unsaved choices in the preview of a new item', function () {
    $chosen = publishedArticle('Choisi');
    $preview = previewRelated([$chosen]);

    expect($preview->exists)->toBeFalse()
        ->and($preview->linkedArticles->modelKeys())->toBe([$chosen->id])
        ->and($preview->load('linkedArticles')->linkedArticles->modelKeys())->toBe([$chosen->id]);
});

it('shows the unsaved image in the preview through a plain belongsTo', function () {
    $media = Media::query()->create(['disk' => 'public', 'path' => 'a.jpg', 'name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);

    $preview = app(BuildPreview::class)->handle(new ArticleModule, ['cover' => $media->id], publishedArticle('Article'));

    expect($preview->coverMedia?->is($media))->toBeTrue();
});

it('is read only', function (Closure $write) {
    $article = chooseRelated(publishedArticle('Article'), publishedArticle('Lié'));

    expect(fn () => $write($article->linkedArticles(), publishedArticle('Autre')))->toThrow(LogicException::class, 'related_articles')
        ->and(Related::query()->count())->toBe(1);
})->with([
    'attach' => fn ($relation, $other) => $relation->attach($other),
    'detach' => fn ($relation) => $relation->detach(),
    'sync' => fn ($relation) => $relation->sync([]),
    'toggle' => fn ($relation, $other) => $relation->toggle($other),
    'updateExistingPivot' => fn ($relation, $other) => $relation->updateExistingPivot($other, ['position' => 3]),
    'save' => fn ($relation, $other) => $relation->save($other),
    'create' => fn ($relation) => $relation->create(['title' => 'Nouveau']),
]);

it('reads related() from the rows already loaded, of any model', function () {
    $tag = Tag::query()->forceCreate(['name' => 'Bois']);
    $live = publishedArticle('En ligne');
    $draft = publishedArticle('Brouillon', ['status' => 'draft']);
    $trashed = publishedArticle('Supprimé');
    $trashed->delete();
    $id = chooseRelated(publishedArticle('Article'), $draft, $tag, $trashed, $live)->id;

    $article = Article::query()->with('relatedItems.related')->findOrFail($id);
    DB::enableQueryLog();

    expect($article->related('related_articles')->modelKeys())->toBe([$tag->id, $live->id])
        ->and($article->related('related_articles', onlyPublished: false)->modelKeys())->toBe([$draft->id, $tag->id, $live->id])
        ->and($article->related('other'))->toBeEmpty()
        ->and(DB::getQueryLog())->toBeEmpty()
        ->and(Article::query()->with('relatedItems')->findOrFail($id)->related('related_articles')->modelKeys())->toBe([$tag->id, $live->id]);
});

it('gives the unsaved choices of a preview even when the stored rows are loaded', function () {
    [$stored, $chosen] = [publishedArticle('Enregistré'), publishedArticle('Choisi')];
    $preview = previewRelated([$chosen], chooseRelated(publishedArticle('Article'), $stored))->load('relatedItems.related');

    expect($preview->related('related_articles')->modelKeys())->toBe([$chosen->id]);
});
