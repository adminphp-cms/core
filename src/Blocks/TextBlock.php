<?php

namespace AdminPhp\Blocks;

use AdminPhp\AdminPhp;
use AdminPhp\Fields\RichText;

/**
 * A formatted text, stored in `body`.
 */
class TextBlock extends Block
{
    protected string $icon = 'pilcrow';

    protected ?string $view = 'adminphp::blocks.text';

    public function title(): string
    {
        return $this->title !== '' ? $this->title : app(AdminPhp::class)->trans('blocks.types.text.title');
    }

    public function description(): string
    {
        return $this->description !== '' ? $this->description : app(AdminPhp::class)->trans('blocks.types.text.description');
    }

    public function form(): array
    {
        $adminPhp = app(AdminPhp::class);

        return [
            RichText::make('body')->label($adminPhp->trans('blocks.types.text.body'))->translatable()->required(),
        ];
    }
}
