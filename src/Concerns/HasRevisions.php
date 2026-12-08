<?php

namespace AdminPhp\Concerns;

use AdminPhp\Enums\RevisionStatus;
use AdminPhp\Models\Revision;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Keeps the versions of a publishable content (with HasPublication): the changes saved on a
 * published content wait in a draft until they are published, and every publication is kept
 * in a history from where it can be restored. Without it, saving a published content changes
 * the site at once.
 */
trait HasRevisions
{
    /**
     * @return MorphMany<Revision, $this>
     */
    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'revisionable')->latest()->latest('id');
    }

    /**
     * Pending changes of a published content, not visible on the site yet.
     *
     * @return MorphOne<Revision, $this>
     */
    public function draftRevision(): MorphOne
    {
        return $this->morphOne(Revision::class, 'revisionable')->where('status', RevisionStatus::Draft);
    }
}
