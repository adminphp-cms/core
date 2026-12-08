<?php

use AdminPhp\AdminPhp;
use AdminPhp\Concerns\HasRevisions;
use AdminPhp\Models\Revision;
use AdminPhp\Modules\Module;
use AdminPhp\Tests\Fixtures\Event;
use AdminPhp\Tests\Fixtures\EventModule;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    actingAsAdmin();
    app(AdminPhp::class)->registerModules([EventModule::class]);
});

function createPublishedEvent(): string
{
    $id = test()->postJson('/admin/api/modules/event/items', ['title' => 'Portes ouvertes'])->assertCreated()->json('data.id');
    test()->postJson("/admin/api/modules/event/items/{$id}/publish")->assertOk();

    return $id;
}

it('publishes without keeping versions', function () {
    $id = createPublishedEvent();

    expect(Event::query()->published()->pluck('id')->all())->toBe([$id])
        ->and(Revision::query()->count())->toBe(0);
});

it('saves the changes of a published item online at once', function () {
    $id = createPublishedEvent();

    $this->putJson("/admin/api/modules/event/items/{$id}", ['title' => 'Journée portes ouvertes'])
        ->assertOk()
        ->assertJsonPath('data.publication.status', 'published')
        ->assertJsonPath('data.publication.hasDraft', false)
        ->assertJsonPath('data.values.title', 'Journée portes ouvertes');

    expect(Event::query()->findOrFail($id)->title)->toBe('Journée portes ouvertes')
        ->and(Revision::query()->count())->toBe(0);
});

it('has no draft nor revision routes', function () {
    $id = createPublishedEvent();

    $this->getJson("/admin/api/modules/event/items/{$id}/revisions")->assertNotFound();
    $this->deleteJson("/admin/api/modules/event/items/{$id}/draft")->assertNotFound();
});

it('lists the publication views without the pending one', function () {
    createPublishedEvent();

    $this->getJson('/admin/api/modules/event/items')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['all' => 1, 'published' => 1, 'unpublished' => 0])
        ->assertJsonPath('data.0.hasDraft', false);

    $this->getJson('/admin/api/modules/event')
        ->assertOk()
        ->assertJsonPath('data.publishable', true)
        ->assertJsonPath('data.revisions', false);
});

it('unpublishes', function () {
    $id = createPublishedEvent();

    $this->postJson("/admin/api/modules/event/items/{$id}/unpublish")
        ->assertOk()
        ->assertJsonPath('data.publication.status', 'draft');
});

it('refuses revisions on a module that is not publishable', function () {
    $model = new class extends Model
    {
        use HasRevisions;
    };

    $module = new class extends Module
    {
        public function form(): array
        {
            return [];
        }
    };

    (fn () => $this->model = $model::class)->call($module);

    $module->hasRevisions();
})->throws(LogicException::class, 'add HasPublication');
