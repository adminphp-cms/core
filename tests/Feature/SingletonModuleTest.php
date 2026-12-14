<?php

use AdminPhp\AdminPhp;
use AdminPhp\Tests\Fixtures\Article;
use AdminPhp\Tests\Fixtures\ArticleModule;
use AdminPhp\Tests\Fixtures\HomePageModule;

beforeEach(function () {
    app(AdminPhp::class)->registerModules([HomePageModule::class]);
    actingAsAdmin();
});

it('tells the admin to open the form of a singleton, before and after it is saved', function () {
    $summary = fn (): array => collect($this->getJson('/admin/api/modules')->assertOk()->json('data'))->firstWhere('name', 'home-page');

    expect($summary())->toMatchArray(['singleton' => true, 'singletonId' => null])
        ->and($this->getJson('/admin/api/modules/home-page')->json('data.singleton'))->toBeTrue()
        ->and($this->getJson('/admin/api/modules/home-page')->json('data.trashable'))->toBeFalse();

    $id = $this->postJson('/admin/api/modules/home-page/items', ['title' => ['fr' => 'Bienvenue']])->assertCreated()->json('data.id');

    expect($summary()['singletonId'])->toBe($id);
});

it('refuses a second item', function () {
    $this->postJson('/admin/api/modules/home-page/items', ['title' => ['fr' => 'Bienvenue']])->assertCreated();

    $this->postJson('/admin/api/modules/home-page/items', ['title' => ['fr' => 'Encore']])
        ->assertConflict()
        ->assertJsonPath('message', 'This content already exists: reload the page to edit it.');

    expect(Article::query()->count())->toBe(1);
});

it('neither duplicates nor deletes the item', function () {
    $id = $this->postJson('/admin/api/modules/home-page/items', ['title' => ['fr' => 'Bienvenue']])->json('data.id');

    $this->postJson("/admin/api/modules/home-page/items/{$id}/duplicate")->assertNotFound();
    $this->deleteJson("/admin/api/modules/home-page/items/{$id}")->assertNotFound();
    $this->postJson('/admin/api/modules/home-page/items/bulk', ['action' => 'trash', 'ids' => [$id]])->assertNotFound();

    expect(Article::query()->count())->toBe(1);
});

it('gives no single item for a module with a listing', function () {
    (new ArticleModule)->singletonItem();
})->throws(LogicException::class, 'is not a singleton');
