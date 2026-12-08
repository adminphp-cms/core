<?php

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\Text;
use AdminPhp\Forms\HasFields;
use AdminPhp\Tests\Fixtures\EventModule;
use AdminPhp\Tests\Fixtures\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    actingAsAdmin();
    app(AdminPhp::class)->registerModules([EventModule::class]);
});

/**
 * Errors of a form declared with fields, validated for the given item.
 *
 * @param  array<int, Field>  $fields
 * @param  array<string, mixed>  $input
 * @return array<string, array<int, string>>
 */
function formErrors(array $fields, array $input, ?Model $item = null, ?Closure $together = null): array
{
    $form = new class($fields, $together)
    {
        use HasFields;

        public function __construct(private array $fields, private ?Closure $together) {}

        public function form(): array
        {
            return $this->fields;
        }

        public function validateTogether(array $values, ?Model $item): array
        {
            return $this->together !== null ? ($this->together)($values, $item) : [];
        }
    };

    try {
        $form->validate($input, item: $item);

        return [];
    } catch (ValidationException $exception) {
        return $exception->errors();
    }
}

it('ignores the edited item in a unique rule', function () {
    $id = $this->postJson('/admin/api/modules/event/items', ['title' => 'Portes ouvertes'])->assertCreated()->json('data.id');

    $this->putJson("/admin/api/modules/event/items/{$id}", ['title' => 'Portes ouvertes'])->assertOk();
    $this->postJson("/admin/api/modules/event/items/{$id}/publish")->assertOk();

    $this->postJson('/admin/api/modules/event/items', ['title' => 'Portes ouvertes'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Cet événement existe déjà.');
});

it('gives the rules closure the edited item, null when creating', function () {
    $items = [];
    $fields = [Text::make('name')->rules(function (?Model $item) use (&$items): array {
        $items[] = $item;

        return [];
    })];
    $tag = new Tag;

    formErrors($fields, ['name' => 'Bois']);
    formErrors($fields, ['name' => 'Bois'], $tag);

    expect($items)->toBe([null, $tag]);
});

it('uses the messages of a field, in every locale and in repeater rows', function () {
    $errors = formErrors([
        Text::make('email')->email()->messages(['email' => 'Adresse e-mail invalide.']),
        Text::make('title')->translatable()->maxLength(5)->messages(['max' => 'Trop long.']),
        Repeater::make('links')->fields([Text::make('url')->required()->messages(['required' => 'Adresse manquante.'])]),
    ], ['email' => 'pas-un-email', 'title' => ['fr' => 'Bien', 'en' => 'Far too long'], 'links' => [['url' => null]]]);

    expect($errors)->toBe([
        'email' => ['Adresse e-mail invalide.'],
        'title.en' => ['Trop long.'],
        'links.0.url' => ['Adresse manquante.'],
    ]);
});

it('checks several fields together once each one is valid', function () {
    $together = fn (array $values, ?Model $item): array => $values['end'] < $values['start'] ? ['end' => 'La fin doit suivre le début.'] : [];
    $fields = [Text::make('start')->required(), Text::make('end')->required()];

    expect(formErrors($fields, ['start' => '2026-05-02', 'end' => '2026-05-01'], together: $together))->toBe(['end' => ['La fin doit suivre le début.']])
        ->and(formErrors($fields, ['start' => '2026-05-01', 'end' => '2026-05-02'], together: $together))->toBe([])
        ->and(array_keys(formErrors($fields, ['start' => '2026-05-02'], together: $together)))->toBe(['end']);
});
