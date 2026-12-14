<?php

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Text;
use AdminPhp\Fields\Toggle;
use AdminPhp\Models\Setting;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\ArticleModule;
use AdminPhp\Tests\Fixtures\ContactSettings;

beforeEach(function () {
    app(AdminPhp::class)->registerSettings(ContactSettings::class);
    actingAsAdmin();
});

it('describes when a field shows in the schema', function () {
    $fields = collect($this->getJson('/admin/api/settings')->assertOk()->json('data.schema.fields'))->keyBy('name');

    expect($fields['email']['visibleWhen'])->toBe(['field' => 'contact_by', 'operator' => 'in', 'values' => ['email']])
        ->and($fields['website_label']['visibleWhen'])->toBe(['field' => 'website', 'operator' => 'filled', 'values' => []])
        ->and($fields['contact_by']['visibleWhen'])->toBeNull();
});

it('validates only the fields shown', function () {
    $this->putJson('/admin/api/settings', ['contact_by' => 'phone', 'email' => '', 'phone' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone'])
        ->assertJsonMissingValidationErrors(['email']);
});

it('keeps the value of a hidden field, to give it back when it shows again', function () {
    Setting::query()->create(['key' => 'email', 'value' => 'bonjour@example.com']);

    $this->putJson('/admin/api/settings', ['contact_by' => 'phone', 'phone' => '0601020304', 'email' => 'not an email'])->assertOk();

    expect(Setting::query()->where('key', 'email')->value('value'))->toBe('bonjour@example.com');
});

it('shows a field for a toggle that is on', function () {
    $this->putJson('/admin/api/settings', ['has_banner' => true, 'banner' => ['fr' => '']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['banner.fr']);

    $this->putJson('/admin/api/settings', ['has_banner' => false, 'banner' => ['fr' => '']])->assertOk();
});

it('shows a field once another one is filled', function () {
    $this->putJson('/admin/api/settings', ['website' => 'https://example.com', 'website_label' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['website_label']);

    $this->putJson('/admin/api/settings', ['website' => '', 'website_label' => ''])->assertOk();
});

it('reads a field left out of the input from what is saved', function () {
    Setting::query()->create(['key' => 'contact_by', 'value' => 'email']);

    $this->putJson('/admin/api/settings', ['email' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('shows a field of a repeater row from the other fields of that row', function () {
    $this->putJson('/admin/api/settings', ['hours' => [
        ['day' => 'Lundi', 'is_closed' => true, 'opening' => ''],
        ['day' => 'Mardi', 'opening' => ''],
    ]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['hours.1.opening'])
        ->assertJsonMissingValidationErrors(['hours.0.opening']);
});

it('reads the field a visibility depends on from the edited item when a draft leaves it out', function () {
    $module = new class extends ArticleModule
    {
        public function form(): array
        {
            return [
                Text::make('title')->translatable(),
                Toggle::make('is_featured'),
                Text::make('lead')->translatable()->required()->visibleWhen('is_featured', true),
            ];
        }
    };

    $featured = Article::query()->forceCreate(['title' => ['fr' => 'Une'], 'slug' => ['fr' => 'une'], 'is_featured' => true]);
    $other = Article::query()->forceCreate(['title' => ['fr' => 'Autre'], 'slug' => ['fr' => 'autre'], 'is_featured' => false]);

    expect(array_keys($module->visibleFields(['title' => ['fr' => 'Une']], $featured)))->toContain('lead')
        ->and(array_keys($module->visibleFields(['title' => ['fr' => 'Autre']], $other)))->not->toContain('lead')
        ->and(array_keys($module->visibleFields(['is_featured' => true], $other)))->toContain('lead');
});
