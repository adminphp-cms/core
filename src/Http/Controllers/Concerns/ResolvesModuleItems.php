<?php

namespace AdminPhp\Http\Controllers\Concerns;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Actions\ManageEditLock;
use AdminPhp\AdminPhp;
use AdminPhp\Modules\Module;
use AdminPhp\Routing\ModuleRoutes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

trait ResolvesModuleItems
{
    /**
     * The module of the current request, named by its route (see ModuleRoutes).
     */
    protected function module(): Module
    {
        $adminPhp = app(AdminPhp::class);
        $name = request()->route()?->getAction(ModuleRoutes::MODULE_ACTION);

        abort_unless(is_string($name) && $adminPhp->hasModule($name), 404);

        return $adminPhp->module($name);
    }

    protected function publishableModule(): Module
    {
        $module = $this->module();

        abort_unless($module->isPublishable(), 404);

        return $module;
    }

    protected function moduleWithRevisions(): Module
    {
        $module = $this->module();

        abort_unless($module->hasRevisions(), 404);

        return $module;
    }

    protected function findItem(Module $module, string $id): Model
    {
        return $module->modelClass()::query()->findOrFail($id);
    }

    /**
     * Stops a change to an item someone else is editing (423 Locked): their editor holds the lock.
     */
    protected function ensureNotLockedByOther(Model $item): void
    {
        $lock = app(ManageEditLock::class)->heldByOther($item, app(AdminPhp::class)->user());

        if ($lock !== null) {
            $adminPhp = app(AdminPhp::class);

            abort(423, $adminPhp->trans('messages.items.locked', ['name' => $lock->user?->name ?? $adminPhp->trans('messages.items.someone')]));
        }
    }

    /**
     * The item as edited in the admin: its pending draft when there is one, else its live values.
     */
    protected function itemResponse(Module $module, Model $item, int $status = 200): JsonResponse
    {
        return response()->json(['data' => app(GetItemData::class)->handle($module, $item->fresh())], $status);
    }
}
