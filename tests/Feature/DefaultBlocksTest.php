<?php

use AdminPhp\Actions\BuildPreview;
use AdminPhp\AdminPhp;
use AdminPhp\Concerns\HasBlocks;
use AdminPhp\Fields\Blocks;
use AdminPhp\Models\Media;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

class PlainArticle extends Model
{
    use HasBlocks;

    protected $table = 'articles';
}

class PlainArticleModule extends Module
{
    protected string $model = PlainArticle::class;

    public function form(): array
    {
        return [Blocks::make('content')];
    }
}

function renderPlainBlock(string $type, array $content): string
{
    app(AdminPhp::class)->registerModules([PlainArticleModule::class]);
    $item = app(BuildPreview::class)->handle(new PlainArticleModule, [
        'content' => [['type' => $type, 'content' => $content]],
    ]);

    return preg_replace('/>\s+</', '><', trim((string) $item->renderBlocks('content')));
}

it('offers a text, an image and a quote unless other blocks are allowed', function () {
    config(['adminphp.locale' => 'fr']);

    expect(array_keys(Blocks::make('content')->blocks()))->toBe(['text', 'image', 'quote'])
        ->and(Blocks::make('content')->block('quote')->title())->toBe('Citation')
        ->and(Blocks::make('content')->allow([])->blocks())->toBe([]);
});

it('renders the blocks out of the box without any view in the application', function () {
    config(['adminphp.blocks.views' => 'none']);
    $media = Media::query()->create(['disk' => 'public', 'path' => 'photo.jpg', 'name' => 'photo.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'width' => 800, 'height' => 600]);

    expect(renderPlainBlock('text', ['body' => ['fr' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Un <b>']]]]]]]))
        ->toBe('<div><p>Un &lt;b&gt;</p></div>')
        ->and(renderPlainBlock('quote', ['quote' => ['fr' => "Ligne <1>\nLigne 2"], 'author' => 'Ramuz']))
        ->toContain('Ligne &lt;1&gt;<br', 'Ligne 2', '<figcaption>Ramuz</figcaption>')
        ->and(renderPlainBlock('image', ['image' => $media->id, 'alt' => ['fr' => 'Un "lac"'], 'caption' => ['fr' => 'Le lac']]))
        ->toContain('<figure><img', 'alt="Un &quot;lac&quot;"', '<figcaption>Le lac</figcaption>')
        ->and(renderPlainBlock('image', ['image' => null]))->toBe('');
});

it('prefers the view of the application', function () {
    $path = sys_get_temp_dir().'/adminphp-views-'.uniqid();
    File::ensureDirectoryExists("{$path}/mine");
    File::put("{$path}/mine/quote.blade.php", '<q>{{ $block->translated(\'quote\') }}</q>');
    View::addLocation($path);
    config(['adminphp.blocks.views' => 'mine']);

    try {
        expect(renderPlainBlock('quote', ['quote' => ['fr' => 'Ici']]))->toBe('<q>Ici</q>');
    } finally {
        File::deleteDirectory($path);
    }
});
