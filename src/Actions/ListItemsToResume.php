<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Enums\RevisionStatus;
use AdminPhp\Models\Media;
use AdminPhp\Models\Revision;
use AdminPhp\Models\User;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What is left to finish, across every module, for the dashboard: the user's own changes waiting
 * to be published, and the contents never put online. The latter are saved in place, without the
 * name of who wrote them, so they are the ones of the whole team.
 */
class ListItemsToResume
{
    public const LIMIT = 4;

    public function __construct(protected AdminPhp $adminPhp, protected BuildPreview $buildPreview) {}

    /**
     * @return array<int, array{module: string, moduleTitle: string, icon: string, itemId: string, title: string, coverUrl: string|null, coverSrcset: string|null, state: 'pending'|'unpublished', at: string}>
     */
    public function handle(User $user): array
    {
        $entries = collect([...$this->pendingChanges($user), ...$this->neverPublished()])
            // A draft may wait on a content that is offline: it shows once.
            ->unique(fn (array $entry): string => $entry['module']->name().':'.$entry['item']->getKey())
            ->sortByDesc(fn (array $entry): int => $entry['at']->getTimestamp())
            ->take(self::LIMIT)
            ->values();

        $locale = $this->adminPhp->defaultLocale();
        $covers = $entries->map(fn (array $entry): ?string => $this->coverId($entry['module'], $entry['item'], $locale));
        $medias = Media::query()->whereKey($covers->filter()->unique()->values()->all())->get()->keyBy('id');

        return $entries->map(fn (array $entry, int $index): array => [
            'module' => $entry['module']->name(),
            'moduleTitle' => $entry['module']->title(),
            'icon' => $entry['module']->icon(),
            'itemId' => (string) $entry['item']->getKey(),
            'title' => $entry['module']->itemTitle($entry['item'], $locale),
            'coverUrl' => $medias->get($covers[$index])?->toAdminArray()['thumbnailUrl'],
            'coverSrcset' => $medias->get($covers[$index])?->srcset(),
            'state' => $entry['state'],
            'at' => $entry['at']->toIso8601String(),
        ])->all();
    }

    /**
     * The items as their draft has them, not as the site shows them.
     *
     * @return array<int, array{module: Module, item: Model, state: 'pending', at: Carbon}>
     */
    protected function pendingChanges(User $user): array
    {
        $names = array_keys(array_filter($this->adminPhp->modules(), fn (Module $module): bool => $module->hasRevisions()));

        return Revision::query()
            ->where('status', RevisionStatus::Draft->value)
            ->where('user_id', $user->getKey())
            ->whereIn('revisionable_type', $names)
            ->with('revisionable')
            ->latest('updated_at')
            ->limit(self::LIMIT)
            ->get()
            ->filter(fn (Revision $draft): bool => $draft->revisionable !== null)
            ->map(function (Revision $draft): array {
                $module = $this->adminPhp->module($draft->revisionable_type);

                return [
                    'module' => $module,
                    'item' => $this->buildPreview->handle($module, $draft->payload, $draft->revisionable),
                    'state' => 'pending',
                    'at' => $draft->updated_at,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{module: Module, item: Model, state: 'unpublished', at: Carbon}>
     */
    protected function neverPublished(): array
    {
        $entries = [];

        foreach ($this->adminPhp->modules() as $module) {
            $model = new ($module->modelClass());

            if (! $module->isPublishable() || ! $model->usesTimestamps()) {
                continue;
            }

            $items = $model->newQuery()
                ->where('status', PublicationStatus::Draft->value)
                ->whereNull('published_at')
                ->whereNotNull($model->getUpdatedAtColumn())
                ->latest($model->getUpdatedAtColumn())
                ->limit(self::LIMIT)
                ->get();

            foreach ($items as $item) {
                $entries[] = ['module' => $module, 'item' => $item, 'state' => 'unpublished', 'at' => Carbon::parse($item->getAttribute($model->getUpdatedAtColumn()))];
            }
        }

        return $entries;
    }

    /**
     * The first image field that is filled, whatever its place in the form.
     */
    protected function coverId(Module $module, Model $item, string $locale): ?string
    {
        foreach ($module->fields() as $field) {
            if ($field->listingType() === 'image' && ($id = $field->listingValue($item, $locale)) !== null) {
                return $id;
            }
        }

        return null;
    }
}
