<?php

use AdminPhp\Actions\GenerateMediaVariants;
use AdminPhp\Jobs\GenerateMediaVariantsJob;
use AdminPhp\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['adminphp.media.sizes' => ['md' => 960, 'sm' => 480, 'xl' => 2400]]);
    actingAsAdmin();
});

function uploadedMedia(int $width, int $height, string $name = 'photo.jpg'): Media
{
    $id = test()->post('/admin/api/medias', ['file' => UploadedFile::fake()->image($name, $width, $height)], ['Accept' => 'application/json'])
        ->assertCreated()
        ->json('data.id');

    return Media::query()->findOrFail($id);
}

it('queues the smaller copies when an image is uploaded', function () {
    Queue::fake();

    $media = uploadedMedia(1200, 800);

    Queue::assertPushed(GenerateMediaVariantsJob::class, fn (GenerateMediaVariantsJob $job): bool => $job->media->is($media));
});

it('makes webp copies of every size smaller than the original, never larger', function () {
    $media = uploadedMedia(1200, 800);

    expect(array_keys($media->variants))->toEqualCanonicalizing(['sm', 'md'])
        ->and($media->variants['sm'])->toMatchArray(['width' => 480, 'height' => 320])
        ->and($media->variants['md'])->toMatchArray(['width' => 960, 'height' => 640])
        ->and($media->variants['md']['path'])->toBe("adminphp/variants/{$media->id}/md.webp");

    Storage::disk('public')->assertExists($media->variants['md']['path']);
    expect(getimagesizefromstring(Storage::disk('public')->get($media->variants['md']['path']))['mime'])->toBe('image/webp');
});

it('gives the url of a size, falling back to the original', function () {
    $media = uploadedMedia(1200, 800);

    expect($media->url('md'))->toEndWith("variants/{$media->id}/md.webp")
        ->and($media->url('xl'))->toBe($media->url())
        ->and($media->url())->toEndWith($media->path)
        ->and($media->toAdminArray()['thumbnailUrl'])->toEndWith('sm.webp');
});

it('lists every width for srcset, the original last', function () {
    $media = uploadedMedia(1200, 800);

    expect($media->srcset())->toBe(sprintf('%s 480w, %s 960w, %s 1200w', $media->url('sm'), $media->url('md'), $media->url()));
});

it('keeps only the original of a gif or an image smaller than every size', function () {
    expect(uploadedMedia(300, 200)->variants)->toBeNull()
        ->and(uploadedMedia(1200, 800, 'anim.gif')->variants)->toBeNull();
});

it('replaces the copies and removes the stale ones when sizes change', function () {
    $media = uploadedMedia(1200, 800);
    $oldSmallPath = $media->variants['sm']['path'];

    config(['adminphp.media.sizes' => ['md' => 960]]);
    app(GenerateMediaVariants::class)->handle($media);

    expect(array_keys($media->fresh()->variants))->toBe(['md']);
    Storage::disk('public')->assertMissing($oldSmallPath);
});

it('leaves out a copy the disk refuses, and keeps the others', function (bool $throws) {
    refuseWrites($throws, 'md.webp');

    $media = uploadedMedia(1200, 800);

    expect(array_keys($media->variants))->toBe(['sm'])
        ->and($media->url('md'))->toBe($media->url())
        ->and($media->srcset())->not->toContain('md.webp');
    Storage::disk('public')->assertExists($media->variants['sm']['path']);
})->with(['a silent disk' => false, 'a disk that throws' => true]);

it('keeps the copies already made when the disk refuses the new ones', function (bool $throws) {
    $media = uploadedMedia(1200, 800);
    $variants = $media->variants;

    refuseWrites($throws);
    app(GenerateMediaVariants::class)->handle($media);

    expect($media->fresh()->variants)->toEqualCanonicalizing($variants);
    Storage::disk('public')->assertExists(array_column($variants, 'path'));
})->with(['a silent disk' => false, 'a disk that throws' => true]);

it('regenerates the copies from the command', function () {
    Queue::fake();
    $media = uploadedMedia(1200, 800);

    expect($media->fresh()->variants)->toBeNull();

    $this->artisan('adminphp:media:regenerate')->assertSuccessful();

    expect(array_keys($media->fresh()->variants))->toEqualCanonicalizing(['sm', 'md']);
});

it('keeps the copies already made when the original cannot be read, and says so', function (Closure $break) {
    $media = uploadedMedia(1200, 800);
    $other = uploadedMedia(1000, 700);
    $variants = $media->variants;
    $break($media->path);
    config(['adminphp.media.sizes' => ['sm' => 480, 'lg' => 800]]);

    $this->artisan('adminphp:media:regenerate')->expectsOutputToContain($media->id)->assertFailed();

    expect($media->fresh())->variants->toEqualCanonicalizing($variants)->width->toBe(1200)
        // The images after it are still processed.
        ->and(array_keys($other->fresh()->variants))->toEqualCanonicalizing(['sm', 'lg']);
    Storage::disk('public')->assertExists(array_column($variants, 'path'));
})->with([
    'missing' => fn (string $path) => Storage::disk('public')->delete($path),
    'empty' => fn (string $path) => Storage::disk('public')->put($path, ''),
    'damaged' => fn (string $path) => Storage::disk('public')->put($path, 'not an image'),
    // Its dimensions can be read, its pixels cannot.
    'cut short' => fn (string $path) => Storage::disk('public')->put($path, substr(Storage::disk('public')->get($path), 0, 300)),
]);

it('tells which images have a copy the disk refused', function (bool $throws) {
    $media = uploadedMedia(1200, 800);
    refuseWrites($throws, 'md.webp');

    $this->artisan('adminphp:media:regenerate')->expectsOutputToContain($media->id)->assertFailed();
})->with(['a silent disk' => false, 'a disk that throws' => true]);

it('renders a responsive image with the blade component', function () {
    $media = uploadedMedia(1200, 800);

    $html = Blade::render('<x-adminphp::image :media="$media" alt="Ferme" sizes="50vw" class="rounded" />', ['media' => $media]);

    expect($html)->toContain('src="'.$media->url().'"')
        ->toContain('srcset="'.$media->srcset().'"')
        ->toContain('sizes="50vw"')
        ->toContain('width="1200" height="800"')
        ->toContain('alt="Ferme"')
        ->toContain('class="rounded"');
});

it('renders nothing for a missing image', function () {
    expect(trim(Blade::render('<x-adminphp::image :media="null" />')))->toBe('');
});

/**
 * A photo taken upright by a phone: stored lying on its side, its left half (red) being the top.
 */
function uprightPhoto(): UploadedFile
{
    $image = imagecreatetruecolor(1200, 800);
    imagefilledrectangle($image, 0, 0, 599, 799, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 600, 0, 1199, 799, imagecolorallocate($image, 0, 0, 255));

    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();

    // An Exif block holding only the orientation 6: "turn by a quarter clockwise".
    $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);

    return UploadedFile::fake()->createWithContent('photo.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
}

it('keeps an upright phone photo upright', function (string $driver) {
    if (! extension_loaded($driver)) {
        $this->markTestSkipped("The {$driver} extension is not installed.");
    }

    config(['adminphp.media.driver' => $driver]);

    $id = $this->post('/admin/api/medias', ['file' => uprightPhoto()], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $media = Media::query()->findOrFail($id);

    $copy = imagecreatefromstring(Storage::disk('public')->get($media->variants['sm']['path']));
    $top = imagecolorsforindex($copy, imagecolorat($copy, 240, 20));
    $bottom = imagecolorsforindex($copy, imagecolorat($copy, 240, 700));

    expect([$media->width, $media->height])->toBe([800, 1200])
        ->and($media->variants['sm'])->toMatchArray(['width' => 480, 'height' => 720])
        ->and($top['red'])->toBeGreaterThan(200)
        ->and($bottom['blue'])->toBeGreaterThan(200);
})->with(['gd', 'imagick']);

it('corrects the dimensions of a phone photo already in the library when its copies are made again', function () {
    $id = $this->post('/admin/api/medias', ['file' => uprightPhoto()], ['Accept' => 'application/json'])->json('data.id');
    $media = Media::query()->findOrFail($id);
    $media->update(['width' => 1200, 'height' => 800]);

    $this->artisan('adminphp:media:regenerate')->assertSuccessful();

    expect([$media->fresh()->width, $media->fresh()->height])->toBe([800, 1200]);
});
