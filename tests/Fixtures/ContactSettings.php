<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\Select;
use AdminPhp\Fields\Text;
use AdminPhp\Fields\Toggle;
use AdminPhp\Settings\Settings;

/**
 * Settings whose fields show depending on others.
 */
class ContactSettings extends Settings
{
    public function form(): array
    {
        return [
            Select::make('contact_by')->label('Contact')->options(['email' => 'E-mail', 'phone' => 'Téléphone']),
            Text::make('email')->label('E-mail')->email()->required()->visibleWhen('contact_by', 'email'),
            Text::make('phone')->label('Téléphone')->tel()->required()->visibleWhen('contact_by', 'phone'),
            Toggle::make('has_banner')->label('Bandeau'),
            Text::make('banner')->label('Texte du bandeau')->translatable()->required()->visibleWhen('has_banner', true),
            Text::make('website')->label('Site')->url(),
            Text::make('website_label')->label('Libellé du site')->required()->visibleWhenFilled('website'),
            Repeater::make('hours')->label('Horaires')->fields([
                Text::make('day')->label('Jour')->required(),
                Toggle::make('is_closed')->label('Fermé'),
                Text::make('opening')->label('Ouverture')->required()->visibleWhen('is_closed', false),
            ]),
        ];
    }
}
