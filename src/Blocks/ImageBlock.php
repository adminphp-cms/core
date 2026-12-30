<?php

namespace AdminPhp\Blocks;

use AdminPhp\AdminPhp;
use AdminPhp\Enums\TextAppearance;
use AdminPhp\Fields\Image;
use AdminPhp\Fields\Text;

/**
 * An image of the library (`image`), its alternative text (`alt`) and its caption (`caption`).
 */
class ImageBlock extends Block
{
    protected string $icon = 'image';

    protected ?string $view = 'adminphp::blocks.image';

    public function title(): string
    {
        return $this->title !== '' ? $this->title : app(AdminPhp::class)->trans('blocks.types.image.title');
    }

    public function description(): string
    {
        return $this->description !== '' ? $this->description : app(AdminPhp::class)->trans('blocks.types.image.description');
    }

    public function form(): array
    {
        $adminPhp = app(AdminPhp::class);

        return [
            Image::make('image')->label($adminPhp->trans('blocks.types.image.image'))->required(),
            Text::make('alt')->label($adminPhp->trans('blocks.types.image.alt'))->note($adminPhp->trans('blocks.types.image.alt_note'))->translatable()->inSidebar(),
            Text::make('caption')->label($adminPhp->trans('blocks.types.image.caption'))->translatable()->appearance(TextAppearance::Caption),
        ];
    }
}
