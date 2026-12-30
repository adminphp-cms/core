<?php

namespace AdminPhp\Blocks;

use AdminPhp\AdminPhp;
use AdminPhp\Enums\TextAppearance;
use AdminPhp\Fields\Text;

/**
 * A quote (`quote`) and who said it (`author`).
 */
class QuoteBlock extends Block
{
    protected string $icon = 'quote';

    protected ?string $view = 'adminphp::blocks.quote';

    public function title(): string
    {
        return $this->title !== '' ? $this->title : app(AdminPhp::class)->trans('blocks.types.quote.title');
    }

    public function description(): string
    {
        return $this->description !== '' ? $this->description : app(AdminPhp::class)->trans('blocks.types.quote.description');
    }

    public function form(): array
    {
        $adminPhp = app(AdminPhp::class);

        return [
            Text::make('quote')->label($adminPhp->trans('blocks.types.quote.quote'))->translatable()->multiline()->required()->appearance(TextAppearance::Quote),
            Text::make('author')->label($adminPhp->trans('blocks.types.quote.author'))->appearance(TextAppearance::Caption),
        ];
    }
}
