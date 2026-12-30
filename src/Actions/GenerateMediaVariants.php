<?php

namespace AdminPhp\Actions;

use AdminPhp\Models\Media;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Spatie\Image\Image;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Throwable;

/**
 * Makes the smaller copies of an image declared in adminphp.media.sizes, on the
 * media's own disk, and replaces the ones made before. Never enlarges an image.
 * When an image cannot be read, it keeps its original only and the site uses it.
 * A copy the disk refuses is left out, or stays the one made before.
 */
class GenerateMediaVariants
{
    public function __construct(protected ReadImageDimensions $readImageDimensions) {}

    public function handle(Media $media): Media
    {
        $disk = Storage::disk($media->disk);
        $previousPaths = array_column($media->variants ?? [], 'path');
        $variants = [];

        if ($this->canResize($media)) {
            $workDirectory = (new TemporaryDirectory)->create();

            try {
                $source = $workDirectory->path('source.'.pathinfo($media->path, PATHINFO_EXTENSION));
                file_put_contents($source, $disk->get($media->path));

                // Also corrects the dimensions of the photos added before their orientation was read.
                [$width, $height] = $this->readImageDimensions->handle($source);
                $media->forceFill(['width' => $width ?? $media->width, 'height' => $height ?? $media->height]);

                $variants = $this->resize($media, $source, $workDirectory);
            } catch (Throwable $exception) {
                Log::warning("AdminPhp could not resize media [{$media->id}]: {$exception->getMessage()}");
                $variants = [];
            } finally {
                $workDirectory->delete();
            }
        }

        $stalePaths = array_diff($previousPaths, array_column($variants, 'path'));

        if ($stalePaths !== []) {
            $disk->delete(array_values($stalePaths));
        }

        $media->forceFill(['variants' => $variants === [] ? null : $variants])->save();

        return $media;
    }

    /**
     * @return array<string, array{path: string, width: int, height: int}>
     */
    protected function resize(Media $media, string $source, TemporaryDirectory $workDirectory): array
    {
        $format = (string) config('adminphp.media.variant_format', 'webp');
        $variants = [];

        foreach ($this->sizes() as $name => $width) {
            if ($media->width !== null && $width >= $media->width) {
                continue;
            }

            $target = $workDirectory->path("{$name}.{$format}");

            Image::useImageDriver((string) config('adminphp.media.driver', 'gd'))
                ->loadFile($source)
                ->width($width)
                ->format($format)
                ->quality((int) config('adminphp.media.variant_quality', 80))
                ->save($target);

            [$variantWidth, $variantHeight] = getimagesize($target) ?: [$width, null];
            $path = $this->variantPath($media, $name, $format);

            if (! $this->store($media, $path, (string) file_get_contents($target))) {
                if (isset($media->variants[$name])) {
                    $variants[$name] = $media->variants[$name];
                }

                continue;
            }

            $variants[$name] = ['path' => $path, 'width' => (int) $variantWidth, 'height' => (int) $variantHeight];
        }

        return $variants;
    }

    /**
     * Whether the disk took the copy. Without the "throw" option, the default of Laravel, it
     * only answers false when it fails.
     */
    protected function store(Media $media, string $path, string $contents): bool
    {
        $reason = "set 'throw' => true on this disk to know why";

        try {
            if (Storage::disk($media->disk)->put($path, $contents)) {
                return true;
            }
        } catch (FilesystemException $exception) {
            $reason = $exception->getMessage();
        }

        Log::warning("AdminPhp could not store the copy [{$path}] of media [{$media->id}] on the disk [{$media->disk}]: {$reason}");

        return false;
    }

    protected function canResize(Media $media): bool
    {
        return str_starts_with($media->mime_type, 'image/') && $media->mime_type !== 'image/gif' && $media->width !== null;
    }

    /**
     * @return array<string, int>
     */
    protected function sizes(): array
    {
        $sizes = array_map(intval(...), (array) config('adminphp.media.sizes', []));
        asort($sizes);

        return $sizes;
    }

    /**
     * Next to the original: adminphp/variants/{media id}/md.webp
     */
    protected function variantPath(Media $media, string $name, string $format): string
    {
        $directory = trim((string) config('adminphp.media.directory', 'adminphp'), '/');

        return "{$directory}/variants/{$media->id}/{$name}.{$format}";
    }
}
