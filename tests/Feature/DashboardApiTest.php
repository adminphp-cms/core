<?php

use AdminPhp\Models\Media;
use AdminPhp\Tests\Fixtures\ArticleModule;

beforeEach(function () {
    $this->admin = actingAsAdmin();
});

it('describes each module with its icon and description', function () {
    expect((new ArticleModule)->toSchema())->toMatchArray([
        'description' => 'Actualités et récits de chantier.',
        'icon' => 'newspaper',
    ]);
});

it('counts published items, offline items and pending changes', function () {
    $publishedId = createArticleItem();
    publishArticleItem($publishedId);
    $this->putJson("/admin/api/modules/article/items/{$publishedId}", ['title' => ['fr' => 'Version 2']]);

    createArticleItem();
    createArticleItem();

    $this->getJson('/admin/api/modules')
        ->assertJsonPath('data.0.count', 3)
        ->assertJsonPath('data.0.counts', ['published' => 1, 'unpublished' => 2, 'pendingChanges' => 1]);
});

it('lists the latest drafts and publications, newest first', function () {
    $id = createArticleItem(['title' => ['fr' => 'Rénover une ferme']]);
    publishArticleItem($id);

    $this->travel(1)->minute();
    $this->putJson("/admin/api/modules/article/items/{$id}", ['title' => ['fr' => 'Rénover une grange']]);

    $this->getJson('/admin/api/activity')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.action', 'saved')
        ->assertJsonPath('data.0.itemTitle', 'Rénover une ferme')
        ->assertJsonPath('data.0.userName', $this->admin->name)
        ->assertJsonPath('data.1.action', 'published')
        ->assertJsonPath('data.1.module', 'article')
        ->assertJsonPath('data.1.moduleTitle', 'Articles')
        ->assertJsonPath('data.1.icon', 'newspaper')
        ->assertJsonPath('data.1.itemId', $id);
});

it('keeps the activity for logged in admins only', function () {
    auth('adminphp')->logout();

    $this->getJson('/admin/api/activity')->assertUnauthorized();
});

it('gives the contents to resume, as their draft has them, newest first', function () {
    $publishedId = createArticleItem(['title' => ['fr' => 'En ligne']]);
    publishArticleItem($publishedId);
    $changedId = createArticleItem(['title' => ['fr' => 'Avant']]);
    publishArticleItem($changedId);

    $this->travel(1)->minute();
    $offlineId = createArticleItem(['title' => ['fr' => 'Jamais publié']]);

    $this->travel(1)->minute();
    $this->putJson("/admin/api/modules/article/items/{$changedId}", ['title' => ['fr' => 'Après']]);

    $this->getJson('/admin/api/resume')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.itemId', $changedId)
        ->assertJsonPath('data.0.title', 'Après')
        ->assertJsonPath('data.0.state', 'pending')
        ->assertJsonPath('data.0.module', 'article')
        ->assertJsonPath('data.1.itemId', $offlineId)
        ->assertJsonPath('data.1.state', 'unpublished');
});

it('leaves out the changes of the others and what was taken offline', function () {
    $changedId = createArticleItem();
    publishArticleItem($changedId);
    $this->putJson("/admin/api/modules/article/items/{$changedId}", ['title' => ['fr' => 'Version 2']]);

    $withdrawnId = createArticleItem();
    publishArticleItem($withdrawnId);
    $this->postJson("/admin/api/modules/article/items/{$withdrawnId}/unpublish")->assertOk();

    actingAsAdmin();

    $this->getJson('/admin/api/resume')->assertOk()->assertJsonCount(0, 'data');
});

it('shows the cover of a content to resume', function () {
    $media = Media::query()->create(['disk' => 'public', 'path' => 'photo.jpg', 'name' => 'photo.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'width' => 800, 'height' => 600]);
    createArticleItem(['cover' => $media->id]);

    $this->getJson('/admin/api/resume')
        ->assertJsonPath('data.0.coverUrl', $media->toAdminArray()['thumbnailUrl'])
        ->assertJsonPath('data.0.coverSrcset', $media->srcset());
});

it('keeps the contents to resume for logged in admins only', function () {
    auth('adminphp')->logout();

    $this->getJson('/admin/api/resume')->assertUnauthorized();
});
