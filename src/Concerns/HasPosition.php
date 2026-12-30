<?php

namespace AdminPhp\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lets editors order the items of a module by hand (drag and drop in the admin listing).
 * Its table needs the column added by the `$table->position()` migration macro.
 * A new item goes last among its siblings.
 *
 * @property int $position
 */
trait HasPosition
{
    public static function bootHasPosition(): void
    {
        // For the inserts that do not go through performInsert(), such as saveOrIgnore().
        static::creating(function (self $model): void {
            $model->placeLast();
        });
    }

    public function initializeHasPosition(): void
    {
        $this->mergeCasts(['position' => 'integer']);
    }

    /**
     * Sets the position without relying on the model events, which seeders often mute.
     *
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query): bool
    {
        $this->placeLast();

        return parent::performInsert($query);
    }

    /**
     * Places a new item last among its siblings, unless it has a position.
     */
    protected function placeLast(): void
    {
        if ($this->getAttribute('position') !== null) {
            return;
        }

        $siblings = $this->newQuery();

        if (in_array(HasNesting::class, class_uses_recursive($this), true)) {
            $siblings->where('parent_id', $this->getAttribute('parent_id'));
        }

        $this->setAttribute('position', ((int) $siblings->max('position')) + 1);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('position'));
    }
}
