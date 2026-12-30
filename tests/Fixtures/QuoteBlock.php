<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Blocks\Block;
use AdminPhp\Enums\TextAppearance;
use AdminPhp\Fields\Text;

class QuoteBlock extends Block
{
    protected string $title = 'Citation';

    protected string $description = 'Citation et son auteur';

    protected string $icon = 'quote';

    protected int $version = 2;

    public function form(): array
    {
        return [
            Text::make('quote')->label('Citation')->translatable()->multiline()->required()->appearance(TextAppearance::Quote),
            Text::make('author')->label('Auteur')->appearance(TextAppearance::Caption),
        ];
    }
}
