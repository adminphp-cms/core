<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Jobs\GenerateMediaVariantsJob;
use AdminPhp\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

/**
 * Adds an uploaded image to the media library. The file gets a random name on the
 * configured disk; its original name is only kept for display. Smaller copies are
 * made by a queued job.
 */
class StoreMedia
{
    public function __construct(
        protected AdminPhp $adminPhp,
        protected ReadImageDimensions $readImageDimensions,
    ) {}

    /**
     * @throws ValidationException When the disk refuses the file: no media is added.
     */
    public function handle(UploadedFile $file): Media
    {
        $disk = (string) config('adminphp.media.disk', 'public');
        $path = $this->store($file, $disk);

        [$width, $height] = $this->readImageDimensions->handle($file->getRealPath());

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
     * Writes the file on the disk and gives its path. A disk without the "throw" option, the
     * default of Laravel, only answers false when it fails.
     *
     * @throws ValidationException
     */
    protected function store(UploadedFile $file, string $disk): string
    {
        $exception = null;

        try {
            $path = $file->storeAs((string) config('adminphp.media.directory', 'adminphp'), $this->fileName($file), $disk);
        } catch (FilesystemException $exception) {
            $path = false;
        }

        if ($path === false) {
            $reason = $exception?->getMessage() ?? "set 'throw' => true on this disk to know why";
            Log::error("AdminPhp could not store a file on the disk [{$disk}]: {$reason}", array_filter(['exception' => $exception]));

            throw ValidationException::withMessages(['file' => $this->adminPhp->trans('messages.media.not_stored')]);
        }

        return $path;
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
}
