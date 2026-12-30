<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Blocks\Block;
use AdminPhp\Enums\TextAppearance;
use AdminPhp\Fields\Image;
use AdminPhp\Fields\Text;

class ImageBlock extends Block
{
    protected string $title = 'Image';

    protected string $description = 'Photo avec légende';

    protected string $icon = 'image';

    public function form(): array
    {
        return [
            Image::make('image')->label('Image')->required(),
            Text::make('alt')->label('Texte alternatif')->translatable()->inSidebar(),
            Text::make('caption')->label('Légende')->translatable()->appearance(TextAppearance::Caption),
        ];
    }
}
