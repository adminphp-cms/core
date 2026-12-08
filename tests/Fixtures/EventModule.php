<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Fields\Text;
use AdminPhp\Modules\Module;

/**
 * A publishable module without drafts nor history of versions.
 */
class EventModule extends Module
{
    protected string $model = Event::class;

    public function form(): array
    {
        return [
            Text::make('title')->required(),
        ];
    }
}
