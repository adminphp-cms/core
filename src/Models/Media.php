<?php

namespace AdminPhp\Models;

use AdminPhp\AdminPhp;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A file of the media library, reusable by any content.
 *
 * @property string $id
 * @property string $disk
 * @property string $path
 * @property string $name Original file name, for people.
 * @property string $mime_type
 * @property int $size In bytes.
 * @property int|null $width
 * @property int|null $height
 * @property int|null $focal_x Point to keep in view when the image is cropped, in percent of its width.
 * @property int|null $focal_y Same, in percent of its height.
 * @property array<string, array{path: string, width: int, height: int}>|null $variants Smaller copies by size name.
 * @property string|null $user_id
 * @property Carbon $created_at
 */
class Media extends Model
{
    use HasUlids;

    protected $fillable = [
        'disk',
        'path',
        'name',
        'mime_type',
        'size',
        'width',
        'height',
        'focal_x',
        'focal_y',
        'variants',
        'user_id',
    ];

    public function getTable(): string
    {
        return app(AdminPhp::class)->table('medias');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'focal_x' => 'integer',
            'focal_y' => 'integer',
            'variants' => 'array',
        ];
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /**
     * Extension of the file, e.g. "pdf", to show its type on the site.
     */
    public function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    /**
     * The medias of the given ids, in that order, without those deleted since:
     * the files of a Files field, e.g. `Media::findInOrder($project->documents)`.
     *
     * @param  array<int, string>|null  $ids
     * @return Collection<int, static>
     */
    public static function findInOrder(?array $ids): Collection
    {
        $ids = array_values(array_filter($ids ?? [], is_string(...)));

        if ($ids === []) {
            return new Collection;
        }

        $medias = static::query()->whereKey($ids)->get()->keyBy(fn (self $media): string => $media->id);

        return new Collection(array_values(array_filter(array_map(fn (string $id): ?self => $medias[$id] ?? null, $ids))));
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function images(Builder $query): void
    {
        $query->where('mime_type', 'like', 'image/%');
    }

    /**
     * Files that are not images: PDF, documents, archives…
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function documents(Builder $query): void
    {
        $query->where('mime_type', 'not like', 'image/%');
    }

    /**
     * Public address of the file, to use in an <img> on the site. With a size name from
     * adminphp.media.sizes, the smaller copy; the original until it exists, or when the
     * image is smaller than that size.
     */
    public function url(?string $size = null): string
    {
        $path = $size === null ? $this->path : ($this->variants[$size]['path'] ?? $this->path);

        return Storage::disk($this->disk)->url($path);
    }

    /**
     * The smallest size of adminphp.media.sizes, used for thumbnails in the admin.
     */
    protected function smallestSizeName(): ?string
    {
        $sizes = (array) config('adminphp.media.sizes', []);
        asort($sizes);

        return array_key_first($sizes);
    }

    /**
     * Every available width of the image, smaller copies then the original, for <img srcset>.
     */
    public function srcset(): string
    {
        // Sorted by width: MySQL does not keep the order of the keys of a JSON column.
        $candidates = collect($this->variants ?? [])
            ->sortBy('width')
            ->map(fn (array $variant): string => Storage::disk($this->disk)->url($variant['path']).' '.$variant['width'].'w')
            ->values();

        if ($this->width !== null) {
            $candidates->push($this->url().' '.$this->width.'w');
        }

        return $candidates->implode(', ');
    }

    /**
     * Admin user who uploaded the file.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Contents showing the media.
     *
     * @return HasMany<MediaUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(MediaUsage::class);
    }

    /**
     * Removes the original file and its smaller copies from the disk, then the media.
     */
    public function deleteWithFiles(): void
    {
        $paths = [$this->path, ...array_column($this->variants ?? [], 'path')];

        $this->delete();

        Storage::disk($this->disk)->delete($paths);
    }

    public function hasFocalPoint(): bool
    {
        return $this->focal_x !== null && $this->focal_y !== null;
    }

    /**
     * The point to keep in view when the image is cropped, the center unless one was chosen.
     *
     * @return array{x: int, y: int}
     */
    public function focalPoint(): array
    {
        return ['x' => $this->focal_x ?? 50, 'y' => $this->focal_y ?? 50];
    }

    /**
     * The focal point as a CSS `object-position`, for an image shown with `object-fit: cover`.
     */
    public function objectPosition(): string
    {
        ['x' => $x, 'y' => $y] = $this->focalPoint();

        return "{$x}% {$y}%";
    }

    /**
     * @return array{id: string, url: string, thumbnailUrl: string|null, name: string, extension: string, mimeType: string, size: int, width: int|null, height: int|null, focalPoint: array{x: int, y: int}|null, createdAt: string}
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url(),
            'thumbnailUrl' => $this->isImage() ? $this->url($this->smallestSizeName()) : null,
            'extension' => $this->extension(),
            'name' => $this->name,
            'mimeType' => $this->mime_type,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'focalPoint' => $this->hasFocalPoint() ? $this->focalPoint() : null,
            'createdAt' => $this->created_at->toIso8601String(),
        ];
    }
}
