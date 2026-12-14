<?php

use AdminPhp\Http\Controllers\SpaController;
use AdminPhp\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Keys of a translation file, nested ones as `group.key`.
 *
 * @param  array<string, mixed>  $lines
 * @return array<int, string>
 */
function translationKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $line) {
        $keys = [...$keys, ...(is_array($line) ? translationKeys($line, "{$prefix}{$key}.") : ["{$prefix}{$key}"])];
    }

    return $keys;
}

/**
 * Serves the admin page from a temporary public folder holding a published manifest.
 */
function withPublishedAdminAssets(Closure $callback): void
{
    $publicPath = sys_get_temp_dir().'/adminphp-public-'.Str::random(8);
    app()->usePublicPath($publicPath);

    File::ensureDirectoryExists("{$publicPath}/vendor/adminphp/.vite");
    File::put("{$publicPath}/vendor/adminphp/.vite/manifest.json", json_encode([
        'resources/js/app.ts' => ['file' => 'assets/app.js', 'css' => ['assets/app.css']],
    ]));

    try {
        $callback();
    } finally {
        File::deleteDirectory($publicPath);
    }
}

it('speaks the language of the application by default', function () {
    app()->setLocale('fr');
    actingAsAdmin();
    User::factory()->editor()->create();

    expect($this->getJson('/admin/api/users')->assertOk()->json('data.*.roleLabel'))->toEqualCanonicalizing(['Administrateur', 'Éditeur']);
});

it('speaks the language set for the admin, whatever the language of the site', function () {
    config(['adminphp.locale' => 'fr']);
    actingAsAdmin();
    User::factory()->editor()->create();

    expect($this->getJson('/admin/api/users')->assertOk()->json('data.*.roleLabel'))->toEqualCanonicalizing(['Administrateur', 'Éditeur']);
    expect(app()->getLocale())->toBe('en');
});

it('gives the admin page its language and its lines', function () {
    config(['adminphp.locale' => 'fr']);

    withPublishedAdminAssets(fn () => $this->get('/admin')
        ->assertOk()
        ->assertSee('<html lang="fr">', escape: false)
        ->assertSee('"locale":"fr"', escape: false)
        ->assertSee('"save":"Enregistrer"', escape: false));
});

it('shows the lines of a language it lacks in English', function () {
    config(['adminphp.locale' => 'de']);

    withPublishedAdminAssets(fn () => $this->get('/admin')->assertOk()->assertSee('"save":"Save"', escape: false));
});

it('has every line in every language it ships', function () {
    $languages = array_map('basename', glob(__DIR__.'/../../lang/*', GLOB_ONLYDIR));
    $groups = array_map(fn (string $file): string => basename($file, '.php'), glob(__DIR__.'/../../lang/en/*.php'));

    expect($languages)->toContain('en', 'fr')
        ->and($groups)->toContain(...SpaController::INTERFACE_GROUPS);

    foreach ($languages as $language) {
        foreach ($groups as $group) {
            $englishKeys = translationKeys(require __DIR__."/../../lang/en/{$group}.php");
            $keys = translationKeys(require __DIR__."/../../lang/{$language}/{$group}.php");

            expect($keys)->toEqualCanonicalizing($englishKeys, "lang/{$language}/{$group}.php differs from English");
        }
    }
});
