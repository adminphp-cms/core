<?php

namespace AdminPhp\Actions;

use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Removes a content from the site. A pending draft is applied right away:
 * once the content is offline its changes no longer need to be kept apart. A draft that is
 * no longer valid (it uses a content deleted since) never keeps the content online: it stays
 * pending, and is applied by the next save that corrects it.
 */
class UnpublishItem
{
    public function __construct(protected SaveModuleContent $saveModuleContent) {}

    public function handle(Module $module, Model $model): Model
    {
        return $model->getConnection()->transaction(function () use ($module, $model): Model {
            $model->forceFill(['status' => PublicationStatus::Draft])->save();

            $draft = $module->hasRevisions() ? $model->draftRevision()->first() : null;

            if ($draft !== null) {
                try {
                    $this->saveModuleContent->handle($module, $draft->payload, $model);
                    $draft->delete();
                } catch (ValidationException) {
                    // The draft is kept as it is.
                }
            }

            return $model;
        });
    }
}
