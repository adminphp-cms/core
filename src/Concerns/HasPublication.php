<?php

namespace AdminPhp\Concerns;

use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Enums\Visibility;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Makes a model publishable: status and publication window. Add HasRevisions to keep the changes
 * of a published content in a draft until they are published, and the history of its versions.
 * Its table needs the columns added by the `$table->publication()` migration macro.
 *
 * @property PublicationStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $publish_start_at
 * @property Carbon|null $publish_end_at
 */
trait HasPublication
{
    public function initializeHasPublication(): void
    {
        $this->mergeCasts([
            'status' => PublicationStatus::class,
            'published_at' => 'datetime',
            'publish_start_at' => 'datetime',
            'publish_end_at' => 'datetime',
        ]);

        $this->attributes['status'] ??= PublicationStatus::Draft->value;
    }

    /**
     * Content the site may show now: published and inside its publication window.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $now = now();

        $query->where($this->qualifyColumn('status'), PublicationStatus::Published->value)
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('publish_start_at'))->orWhere($this->qualifyColumn('publish_start_at'), '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('publish_end_at'))->orWhere($this->qualifyColumn('publish_end_at'), '>', $now));
    }

    public function isPublished(): bool
    {
        return $this->status === PublicationStatus::Published;
    }

    public function visibility(): Visibility
    {
        if (! $this->isPublished()) {
            return Visibility::Draft;
        }

        if ($this->publish_start_at?->isFuture()) {
            return Visibility::Scheduled;
        }

        if ($this->publish_end_at !== null && ! $this->publish_end_at->isFuture()) {
            return Visibility::Expired;
        }

        return Visibility::Live;
    }
}
