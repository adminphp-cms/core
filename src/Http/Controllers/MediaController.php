<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\Actions\ListMediaUsages;
use AdminPhp\Actions\StoreMedia;
use AdminPhp\AdminPhp;
use AdminPhp\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\File;

/**
 * The media library: list, search, upload and delete images.
 */
class MediaController
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $type = $request->query('type');

        $medias = Media::query()
            ->withCount('usages')
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%", caseSensitive: false))
            ->when($type === 'image', fn ($query) => $query->images())
            ->when($type === 'document', fn ($query) => $query->documents())
            ->latest()
            ->latest('id')
            ->paginate(48);

        return response()->json([
            'data' => $medias->getCollection()->map(fn (Media $media): array => [...$media->toAdminArray(), 'usageCount' => $media->usages_count])->all(),
            'meta' => [
                'currentPage' => $medias->currentPage(),
                'lastPage' => $medias->lastPage(),
                'total' => $medias->total(),
            ],
        ]);
    }

    /**
     * The media with the contents using it.
     */
    public function show(ListMediaUsages $listMediaUsages, string $id): JsonResponse
    {
        $media = Media::query()->findOrFail($id);
        $usages = $listMediaUsages->handle($media);

        return response()->json(['data' => [...$media->toAdminArray(), 'usageCount' => count($usages), 'usages' => $usages]]);
    }

    /**
     * Sets the focal point of an image (both coordinates, in percent), or clears it with nulls.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $media = Media::query()->findOrFail($id);

        abort_unless($media->isImage(), 422, app(AdminPhp::class)->trans('messages.media.focal_point_images_only'));

        $validated = $request->validate([
            'focal_x' => ['present', 'nullable', 'integer', 'between:0,100', 'required_with:focal_y'],
            'focal_y' => ['present', 'nullable', 'integer', 'between:0,100', 'required_with:focal_x'],
        ]);

        $media->update($validated);

        return response()->json(['data' => $media->toAdminArray()]);
    }

    /**
     * Deletes a media and its files, unless a content still uses it: a deleted file
     * would leave a hole, or a broken link, on the site.
     */
    public function destroy(string $id): Response
    {
        $media = Media::query()->findOrFail($id);
        $usageCount = $media->usages()->count();

        abort_if($usageCount > 0, 409, app(AdminPhp::class)->transChoice(
            $media->isImage() ? 'messages.media.image_in_use' : 'messages.media.file_in_use',
            $usageCount,
        ));

        $media->deleteWithFiles();

        return response()->noContent();
    }

    public function store(Request $request, StoreMedia $storeMedia): JsonResponse
    {
        $request->validate([
            'file' => [
                'required',
                File::types([...config('adminphp.media.mimes', ['jpg', 'jpeg', 'png', 'webp', 'gif']), ...config('adminphp.media.document_mimes', ['pdf'])])
                    ->max((int) config('adminphp.media.max_size', 10240)),
            ],
        ]);

        $media = $storeMedia->handle($request->file('file'));

        return response()->json(['data' => $media->toAdminArray()], 201);
    }
}
