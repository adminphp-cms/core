<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Jobs\GenerateMediaVariantsJob;
use AdminPhp\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Adds an uploaded image to the media library. The file gets a random name on the
 * configured disk; its original name is only kept for display. Smaller copies are
 * made by a queued job.
 */
class StoreMedia
{
    public function __construct(protected AdminPhp $adminPhp) {}

    public function handle(UploadedFile $file): Media
    {
        $disk = (string) config('adminphp.media.disk', 'public');
        $path = $file->storeAs((string) config('adminphp.media.directory', 'adminphp'), $this->fileName($file), $disk);

        [$width, $height] = $this->dimensions($file);

        $media = Media::query()->create([
            'disk' => $disk,
            'path' => $path,
            'name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'width' => $width,
            'height' => $height,
            'user_id' => $this->adminPhp->user()?->getKey(),
        ]);

        GenerateMediaVariantsJob::dispatch($media);

        return $media;
    }

    /**
     * A random name with the extension the file came with when the library accepts it:
     * guessed from the content, a CSV would become a .txt.
     */
    protected function fileName(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $accepted = [...config('adminphp.media.mimes', []), ...config('adminphp.media.document_mimes', [])];

        if (! in_array($extension, $accepted, true)) {
            return $file->hashName();
        }

        return Str::random(40).'.'.$extension;
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    protected function dimensions(UploadedFile $file): array
    {
        $size = @getimagesize($file->getRealPath());

        return $size === false ? [null, null] : [$size[0], $size[1]];
    }
}
