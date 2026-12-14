<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\Media;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    actingAsAdmin();

    $this->image = Media::query()->findOrFail(
        $this->post('/admin/api/medias', ['file' => UploadedFile::fake()->image('terrasse.jpg', 1200, 800)], ['Accept' => 'application/json'])->json('data.id'),
    );
});

it('keeps the center of an image until a focal point is chosen', function () {
    expect($this->image->hasFocalPoint())->toBeFalse()
        ->and($this->image->focalPoint())->toBe(['x' => 50, 'y' => 50])
        ->and($this->image->toAdminArray()['focalPoint'])->toBeNull();
});

it('saves the focal point of an image', function () {
    $this->putJson("/admin/api/medias/{$this->image->id}", ['focal_x' => 30, 'focal_y' => 75])
        ->assertOk()
        ->assertJsonPath('data.focalPoint', ['x' => 30, 'y' => 75]);

    expect($this->image->fresh()->objectPosition())->toBe('30% 75%');
});

it('brings the focal point back to the center', function () {
    $this->image->update(['focal_x' => 30, 'focal_y' => 75]);

    $this->putJson("/admin/api/medias/{$this->image->id}", ['focal_x' => null, 'focal_y' => null])
        ->assertOk()
        ->assertJsonPath('data.focalPoint', null);

    expect($this->image->fresh()->hasFocalPoint())->toBeFalse();
});

it('refuses a focal point outside the image or with one coordinate', function (array $values, string $error) {
    $this->putJson("/admin/api/medias/{$this->image->id}", $values)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$error]);
})->with([
    'too far right' => [['focal_x' => 101, 'focal_y' => 50], 'focal_x'],
    'above the top' => [['focal_x' => 50, 'focal_y' => -1], 'focal_y'],
    'only across' => [['focal_x' => 50, 'focal_y' => null], 'focal_y'],
]);

it('gives no focal point to a document', function () {
    $document = Media::query()->findOrFail(
        $this->post('/admin/api/medias', ['file' => UploadedFile::fake()->create('menu.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->json('data.id'),
    );

    $this->putJson("/admin/api/medias/{$document->id}", ['focal_x' => 30, 'focal_y' => 75])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Only an image has a focal point.');
});

it('keeps the focal point in view on the site', function () {
    $this->image->update(['focal_x' => 30, 'focal_y' => 75]);

    $html = Blade::render('<x-adminphp::image :media="$media" class="object-cover" style="aspect-ratio: 1" />', ['media' => $this->image->fresh()]);

    expect($html)->toContain('style="object-position: 30% 75%; aspect-ratio: 1"')
        ->toContain('class="object-cover"');
});

it('leaves the image as it is without a focal point', function () {
    $html = Blade::render('<x-adminphp::image :media="$media" class="object-cover" />', ['media' => $this->image]);

    expect($html)->not->toContain('object-position');
});

it('adds the focal point to a media library made before it', function () {
    $table = app(AdminPhp::class)->table('medias');
    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn(['focal_x', 'focal_y']));

    (require __DIR__.'/../../database/migrations/add_focal_point_to_adminphp_medias_table.php')->up();

    expect(Schema::hasColumns($table, ['focal_x', 'focal_y']))->toBeTrue();
});
