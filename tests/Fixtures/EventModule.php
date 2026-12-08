<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Fields\Text;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * A publishable module without drafts nor history of versions, and a title unique among the events.
 */
class EventModule extends Module
{
    protected string $model = Event::class;

    public function form(): array
    {
        return [
            Text::make('title')
                ->required()
                ->rules(fn (?Model $item) => [Rule::unique('events', 'title')->ignore($item)])
                ->messages(['unique' => 'Cet événement existe déjà.']),
        ];
    }
}
