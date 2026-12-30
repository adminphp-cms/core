<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Enums\RevisionStatus;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Saves the changes made in the admin without touching what the site shows.
 *
 * - Content that is not published (or a module without publication) is saved
 *   in place: nobody sees it yet, so there is nothing to protect. A draft left
 *   by its unpublication is applied with the changes.
 * - Content that is published keeps its live values: the changes are merged
 *   into its single draft revision until they are published.
 */
class SaveDraft
{
    public function __construct(
        protected SaveModuleContent $saveModuleContent,
        protected GetFormData $getFormData,
        protected AdminPhp $adminPhp,
        protected SyncMediaUsages $syncMediaUsages,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(Module $module, Model $model, array $input): Model
    {
        if (! $module->hasRevisions() || ! $model->isPublished()) {
            return $this->saveInPlace($module, $model, $input);
        }

        $validated = $module->validate($input, onlyPresentFields: true, item: $model);

        $model->getConnection()->transaction(function () use ($module, $model, $validated): void {
            // Serializes concurrent saves so a content never gets two drafts.
            $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->first();

            $draft = $model->draftRevision()->first();

            $payload = [
                ...$this->getFormData->handle($module, $model),
                ...($draft->payload ?? []),
                ...$validated,
            ];

            $userId = $this->adminPhp->user()?->getKey();

            if ($draft === null) {
                $model->draftRevision()->create(['status' => RevisionStatus::Draft, 'payload' => $payload, 'user_id' => $userId]);
            } else {
                $draft->update(['payload' => $payload, 'user_id' => $userId]);
            }

            $this->syncMediaUsages->forItem($module, $model);
        });

        return $model;
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    protected function saveInPlace(Module $module, Model $model, array $input): Model
    {
        $draft = $module->hasRevisions() ? $model->draftRevision()->first() : null;

        if ($draft === null) {
            return $this->saveModuleContent->handle($module, $input, $model);
        }

        return $model->getConnection()->transaction(function () use ($module, $model, $input, $draft): Model {
            $this->saveModuleContent->handle($module, [...$draft->payload, ...$input], $model);
            $draft->delete();
            $this->syncMediaUsages->forItem($module, $model);

            return $model;
        });
    }
}
