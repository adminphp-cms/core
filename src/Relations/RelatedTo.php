<?php

namespace AdminPhp\Relations;

use AdminPhp\Models\Related;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Arr;
use LogicException;

/**
 * The contents of one model chosen in a Browser field, in their chosen order (see
 * HasRelated::relatedTo()). Read only: the admin writes the choices. On the model of a
 * preview, it reads the unsaved choices instead of the stored ones.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphToMany<TRelatedModel, TDeclaringModel>
 */
class RelatedTo extends MorphToMany
{
    /**
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $parent
     */
    public function __construct(Builder $query, Model $parent, protected string $browserName)
    {
        parent::__construct(
            $query,
            $parent,
            'subject',
            (new Related)->getTable(),
            'subject_id',
            'related_id',
            $parent->getKeyName(),
            $query->getModel()->getKeyName(),
        );

        // The type of the chosen content needs no condition: the ids are ULIDs, unique across models.
        $this->wherePivot('browser_name', $browserName)->withPivot('position')->orderByPivot('position');
    }

    public function addConstraints()
    {
        parent::addConstraints();

        if (static::$constraints) {
            $this->readPreviewedChoices([$this->parent]);
        }
    }

    public function addEagerConstraints(array $models)
    {
        parent::addEagerConstraints($models);

        $this->readPreviewedChoices($models);
    }

    /**
     * When some of the models are previews, joins their unsaved choices in place of the stored
     * rows, under the name of the table: the rest of the query, whatever the view adds to it,
     * stays the same.
     *
     * @param  array<int, Model>  $models
     */
    protected function readPreviewedChoices(array $models): void
    {
        $storedKeys = [];
        $previews = [];

        foreach ($models as $model) {
            $references = method_exists($model, 'previewedRelated') ? $model->previewedRelated($this->browserName) : null;

            if ($references === null) {
                $storedKeys[] = $model->getKey();
            } else {
                $previews[] = [$model->getKey(), $references];
            }
        }

        if ($previews === []) {
            return;
        }

        $query = $this->query->getQuery();

        $choices = $query->newQuery()
            ->from($this->table)
            ->select(['subject_type', 'subject_id', 'browser_name', 'related_id', 'position'])
            ->where('subject_type', $this->morphClass)
            ->where('browser_name', $this->browserName)
            ->whereIn('subject_id', $storedKeys);

        foreach ($previews as [$key, $references]) {
            foreach (array_values($references) as $position => $reference) {
                $choices->unionAll($query->newQuery()->selectRaw("?, ?, ?, ?, {$position}", [$this->morphClass, $key, $this->browserName, $reference['id']]));
            }
        }

        $join = Arr::first($query->joins, fn ($join): bool => $join->table === $this->table);
        $join->table = $query->raw("({$choices->toSql()}) as {$query->getGrammar()->wrapTable($this->table)}");

        $query->bindings['join'] = [...$choices->getBindings(), ...$query->bindings['join']];
    }

    public function attach($ids, array $attributes = [], $touch = true)
    {
        $this->refuseToWrite();
    }

    public function detach($ids = null, $touch = true)
    {
        $this->refuseToWrite();
    }

    public function sync($ids, $detaching = true)
    {
        $this->refuseToWrite();
    }

    public function toggle($ids, $touch = true)
    {
        $this->refuseToWrite();
    }

    public function updateExistingPivot($id, array $attributes, $touch = true)
    {
        $this->refuseToWrite();
    }

    public function save(Model $model, array $pivotAttributes = [], $touch = true)
    {
        $this->refuseToWrite();
    }

    public function create(array $attributes = [], array $joining = [], $touch = true)
    {
        $this->refuseToWrite();
    }

    protected function refuseToWrite(): never
    {
        throw new LogicException("The contents chosen in the Browser field [{$this->browserName}] are read only here: the admin writes them. From code, use relatedItems().");
    }
}
