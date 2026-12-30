<?php

namespace AdminPhp\Actions;

use AdminPhp\Models\Media;

/**
 * A page of the media library, the latest first: searched by name, narrowed to images or documents.
 */
class ListMedias
{
    public const PER_PAGE = 48;

    /**
     * @param  array{search?: string, type?: string|null, page?: int}  $options
     * @return array{data: array<int, array<string, mixed>>, meta: array{currentPage: int, lastPage: int, perPage: int, total: int}}
     */
    public function handle(array $options = []): array
    {
        $search = trim($options['search'] ?? '');
        $type = $options['type'] ?? null;

        $medias = Media::query()
            ->withCount('usages')
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%", caseSensitive: false))
            ->when($type === 'image', fn ($query) => $query->images())
            ->when($type === 'document', fn ($query) => $query->documents())
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE, page: max(1, (int) ($options['page'] ?? 1)));

        return [
            'data' => $medias->getCollection()->map(fn (Media $media): array => [...$media->toAdminArray(), 'usageCount' => $media->usages_count])->all(),
            'meta' => [
                'currentPage' => $medias->currentPage(),
                'lastPage' => $medias->lastPage(),
                'perPage' => $medias->perPage(),
                'total' => $medias->total(),
            ],
        ];
    }
}
