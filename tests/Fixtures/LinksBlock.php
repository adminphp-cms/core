<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Blocks\Block;
use AdminPhp\Fields\Browser;
use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\Text;
use AdminPhp\Models\Block as BlockModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A block mixing chosen articles and a list of free links.
 */
class LinksBlock extends Block
{
    protected string $title = 'Liens';

    protected string $description = 'Liste de liens';

    protected string $icon = 'link';

    public function form(): array
    {
        return [
            Browser::make('articles')->label('Articles')->modules([ArticleModule::class]),
            Repeater::make('links')->label('Liens')->fields([
                Text::make('label')->label('Texte')->translatable()->required(),
                Text::make('url')->label('Adresse')->required(),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(BlockModel $block, Model $item): array
    {
        return [
            'linkCount' => count($block->content['links'] ?? []),
            'block' => 'cannot replace the block',
        ];
    }
}
