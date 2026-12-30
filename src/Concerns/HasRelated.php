<?php

namespace AdminPhp\Concerns;

use AdminPhp\Enums\Visibility;
use AdminPhp\Models\Related;
use AdminPhp\Relations\RelatedTo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Gives a model read access to the contents chosen in its Browser fields, e.g. to render them on the site.
 */
trait HasRelated
{
    /**
     * Choices of an unsaved preview, by Browser field name.
     *
     * @var array<string, array<int, array{type: string, id: string}>>
     */
    protected array $previewRelated = [];

    /**
     * Used by previews: related() and relatedTo() give these choices instead of the stored ones.
     *
     * @param  array<int, array{type: string, id: string}>  $references
     */
    public function setPreviewRelated(string $browser, array $references): void
    {
        $this->previewRelated[$browser] = $references;
    }

    /**
     * Choices of the unsaved preview for the given Browser field, null when it reads the stored ones.
     *
     * @return array<int, array{type: string, id: string}>|null
     */
    public function previewedRelated(string $browser): ?array
    {
        return $this->previewRelated[$browser] ?? null;
    }

    /**
     * Declares the contents of one model chosen in a Browser field as a relationship, in their
     * chosen order, to eager load and query them:
     *
     *     public function spots(): MorphToMany
     *     {
     *         return $this->relatedTo(Spot::class, 'spots');
     *     }
     *
     * Only the contents the site may show are given, unless $onlyPublished is false. For a field
     * of several modules, declare one relationship per model, or use related().
     *
     * @template TRelated of Model
     *
     * @param  class-string<TRelated>  $model
     * @return RelatedTo<TRelated, $this>
     */
    protected function relatedTo(string $model, string $browser, bool $onlyPublished = true): RelatedTo
    {
        $instance = $this->newRelatedInstance($model);
        $relation = new RelatedTo($instance->newQuery(), $this, $browser);

        if ($onlyPublished && in_array(HasPublication::class, class_uses_recursive($model), true)) {
            // In a query of its own: when a model is linked to itself, whereHas() would check
            // the publication window of the wrong side.
            $relation->whereIn($instance->getQualifiedKeyName(), $instance->newQueryWithoutScopes()->published()->select($instance->getQualifiedKeyName()));
        }

        return $relation;
    }

    /**
     * Rows of all the Browser fields of the model.
     *
     * @return MorphMany<Related, $this>
     */
    public function relatedItems(): MorphMany
    {
        return $this->morphMany(Related::class, 'subject')->orderBy('position');
    }

    /**
     * Contents chosen in the given Browser field, in their chosen order. Only the ones
     * the site may show are returned, unless $onlyPublished is false. Makes no query when
     * `relatedItems.related` is eager loaded, e.g. for the links of a menu.
     *
     * @return Collection<int, Model>
     */
    public function related(string $browser, bool $onlyPublished = true): Collection
    {
        if (array_key_exists($browser, $this->previewRelated)) {
            return Related::resolve($this->previewRelated[$browser], $onlyPublished);
        }

        $rows = $this->relationLoaded('relatedItems')
            ? $this->relatedItems->where('browser_name', $browser)->sortBy('position')->values()
            : $this->relatedItems()->where('browser_name', $browser)->get(['related_type', 'related_id']);

        if ($rows->every(fn (Related $related): bool => $related->relationLoaded('related'))) {
            return new Collection($rows->map(fn (Related $related): ?Model => $related->related)
                ->filter(fn (?Model $model): bool => $model !== null && (! $onlyPublished || $this->isShownOnSite($model)))
                ->values()
                ->all());
        }

        $references = $rows
            ->map(fn (Related $related): array => ['type' => $related->related_type, 'id' => $related->related_id])
            ->all();

        return Related::resolve($references, $onlyPublished);
    }

    /**
     * Same as the published() scope, for a content already loaded.
     */
    private function isShownOnSite(Model $model): bool
    {
        return ! in_array(HasPublication::class, class_uses_recursive($model), true) || $model->visibility() === Visibility::Live;
    }
}
