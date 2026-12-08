<?php

use AdminPhp\AdminPhp;
use AdminPhp\Facades\AdminPhpRoutes;
use AdminPhp\Http\Middleware\Authorize;
use AdminPhp\Routing\ModuleRoutes;
use AdminPhp\Tests\Fixtures\Page;
use AdminPhp\Tests\Fixtures\PageController;
use AdminPhp\Tests\Fixtures\PageModule;
use AdminPhp\Tests\Fixtures\Tag;
use AdminPhp\Tests\Fixtures\TagModule;
use Illuminate\Support\Facades\Route;

it('registers the modules declared in the routes file', function () {
    actingAsAdmin();

    expect(app(AdminPhp::class)->module('page'))->toBeInstanceOf(PageModule::class);

    $this->getJson('/admin/api/modules')
        ->assertOk()
        ->assertJsonFragment(['name' => 'page']);
});

it('serves a declared module with its own controller', function () {
    actingAsAdmin();

    $id = $this->postJson('/admin/api/modules/page/items', ['title' => ['fr' => 'Accueil']])
        ->assertCreated()
        ->json('data.id');

    $this->getJson('/admin/api/modules/page/items')
        ->assertOk()
        ->assertHeader('X-Module-Controller', 'page')
        ->assertJsonPath('data.0.id', $id);

    $this->deleteJson("/admin/api/modules/page/items/{$id}")->assertNoContent();

    expect(Page::onlyTrashed()->find($id))->not->toBeNull()
        ->and(Route::has('adminphp.api.modules.page.items.index'))->toBeTrue();
});

it('keeps serving the modules registered without the routes file with the default controller', function () {
    actingAsAdmin();

    $this->getJson('/admin/api/modules/article/items')
        ->assertOk()
        ->assertHeaderMissing('X-Module-Controller');
});

it('gives its own routes to a module registered after the admin routes', function () {
    actingAsAdmin();
    app(AdminPhp::class)->registerModules([TagModule::class]);

    $this->getJson('/admin/api/modules/tag/items')->assertOk();

    expect(Route::has('adminphp.api.modules.tag.items.index'))->toBeTrue()
        ->and(Route::getRoutes()->getByName('adminphp.api.modules.tag.items.index')->gatherMiddleware())->toContain(Authorize::class);
});

it('reads the routes file again without defining routes, as when they come from the cache', function () {
    $adminPhp = new AdminPhp;
    $routeCount = count(Route::getRoutes()->getRoutes());
    app()->instance(ModuleRoutes::class, new ModuleRoutes($adminPhp, app('router')));
    AdminPhpRoutes::clearResolvedInstance(ModuleRoutes::class);

    app(ModuleRoutes::class)->load();

    expect($adminPhp->hasModule('page'))->toBeTrue()
        ->and(app(ModuleRoutes::class)->controllerFor('page'))->toBe(PageController::class)
        ->and(count(Route::getRoutes()->getRoutes()))->toBe($routeCount);
});

it('refuses a controller that does not extend ModuleController', function () {
    AdminPhpRoutes::module(PageModule::class, Tag::class);
})->throws(InvalidArgumentException::class, 'must extend');
