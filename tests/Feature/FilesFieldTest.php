<?php

use AdminPhp\Models\Block;
use AdminPhp\Models\Media;
use AdminPhp\Models\MediaUsage;
use AdminPhp\Tests\Fixtures\Article;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('public');
    actingAsAdmin();
});

function uploadFile(UploadedFile $file): TestResponse
{
    return test()->post('/admin/api/medias', ['file' => $file], ['Accept' => 'application/json']);
}

function uploadDocument(string $name = 'devis.pdf'): string
{
    return uploadFile(UploadedFile::fake()->create($name, 100, 'application/pdf'))->assertCreated()->json('data.id');
}

it('takes documents in the library, without thumbnail', function () {
    uploadFile(UploadedFile::fake()->create('Devis 2026.pdf', 100, 'application/pdf'))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Devis 2026.pdf')
        ->assertJsonPath('data.extension', 'pdf')
        ->assertJsonPath('data.thumbnailUrl', null)
        ->assertJsonPath('data.width', null);

    expect(Media::query()->sole()->variants)->toBeNull();
});

it('keeps the extension a document came with', function () {
    uploadFile(UploadedFile::fake()->createWithContent('Tarifs.csv', "a;b\n1;2\n"))
        ->assertCreated()
        ->assertJsonPath('data.extension', 'csv');
});

it('lists the images or the documents of the library', function () {
    uploadDocument();
    uploadFile(UploadedFile::fake()->image('ferme.jpg'))->assertCreated();

    $this->getJson('/admin/api/medias?type=document')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'devis.pdf');
    $this->getJson('/admin/api/medias?type=image')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'ferme.jpg');
    $this->getJson('/admin/api/medias')->assertOk()->assertJsonPath('meta.total', 2);
});

it('saves the files of an item in their order and records their use', function () {
    $first = uploadDocument('plan.pdf');
    $second = uploadDocument('devis.pdf');

    $id = $this->postJson('/admin/api/modules/article/items', ['title' => ['fr' => 'Grange'], 'documents' => [$second, $first]])
        ->assertCreated()
        ->assertJsonPath('data.values.documents', [$second, $first])
        ->json('data.id');

    $article = Article::query()->findOrFail($id);

    expect(Media::findInOrder($article->documents)->pluck('name')->all())->toBe(['devis.pdf', 'plan.pdf'])
        ->and(MediaUsage::query()->where('usable_id', $id)->pluck('media_id')->sort()->values()->all())->toBe(collect([$first, $second])->sort()->values()->all());

    $this->deleteJson("/admin/api/medias/{$first}")->assertStatus(409)->assertJsonPath('message', 'Ce fichier est utilisé par 1 contenu : retirez-le d’abord.');
});

it('refuses more files than the field allows, unknown or repeated ones', function (array $documents) {
    $this->postJson('/admin/api/modules/article/items', ['title' => ['fr' => 'Grange'], 'documents' => $documents])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['documents']);
})->with([
    'more than max(3)' => fn () => [uploadDocument('a.pdf'), uploadDocument('b.pdf'), uploadDocument('c.pdf'), uploadDocument('d.pdf')],
    'unknown' => fn () => ['01ARZ3NDEKTSV4RRFFQ69G5FAV'],
    'twice the same' => function () {
        $id = uploadDocument();

        return [$id, $id];
    },
]);

it('only takes images in an Image field', function () {
    $this->postJson('/admin/api/modules/article/items', ['title' => ['fr' => 'Grange'], 'cover' => uploadDocument()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cover']);
});

it('skips deleted files when reading them back', function () {
    $kept = uploadDocument('plan.pdf');

    expect(Media::findInOrder(['01ARZ3NDEKTSV4RRFFQ69G5FAV', $kept])->pluck('id')->all())->toBe([$kept])
        ->and(Media::findInOrder(null))->toHaveCount(0)
        ->and((new Block(['content' => ['files' => [$kept]]]))->files('files')->sole()->name)->toBe('plan.pdf');
});
