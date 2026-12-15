<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Fields\Slug;
use AdminPhp\Fields\Text;
use AdminPhp\Modules\Module;

/**
 * A single content, edited straight from its form.
 */
class HomePageModule extends Module
{
    protected string $model = Article::class;

    protected string $title = 'Accueil';

    protected bool $isSingleton = true;

    public function form(): array
    {
        return [
            Text::make('title')->label('Titre')->translatable()->required(),
            Slug::make('slug')->from('title')->translatable(),
        ];
    }
}
