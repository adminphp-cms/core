<?php

namespace AdminPhp\Mcp\Tools\Concerns;

use AdminPhp\Actions\ManageEditLock;
use AdminPhp\AdminPhp;
use AdminPhp\Modules\Module;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Response;

trait ResolvesModules
{
    /**
     * The `module` argument shared by the tools working on the items of a module.
     */
    protected function moduleArgument(JsonSchema $schema): Type
    {
        return $schema->string()
            ->description('Name of the module, as given by list-modules (e.g. "article").')
            ->required();
    }

    /**
     * The module named by the request, or an error telling which modules exist.
     */
    protected function resolveModule(mixed $name): Module|Response
    {
        $adminPhp = app(AdminPhp::class);

        if (is_string($name) && $adminPhp->hasModule($name)) {
            return $adminPhp->module($name);
        }

        return Response::error(sprintf(
            'There is no module named [%s]. Modules: %s.',
            is_scalar($name) ? $name : '',
            implode(', ', array_keys($adminPhp->modules())),
        ));
    }

    /**
     * The `id` argument of the tools working on one item.
     */
    protected function idArgument(JsonSchema $schema): Type
    {
        return $schema->string()->description('Id of the item, as given by list-items (or by list-modules for a singleton).')->required();
    }

    /**
     * The item of the module with the given id, or an error saying there is none.
     */
    protected function resolveItem(Module $module, mixed $id): Model|Response
    {
        $item = is_scalar($id) ? $module->modelClass()::query()->find($id) : null;

        return $item ?? Response::error(sprintf('The module [%s] has no item with the id [%s].', $module->name(), is_scalar($id) ? $id : ''));
    }

    /**
     * An error when someone has the item open in the admin: their editor holds its lock.
     */
    protected function lockedError(Model $item): ?Response
    {
        $adminPhp = app(AdminPhp::class);
        $lock = app(ManageEditLock::class)->heldByOther($item, $adminPhp->user());

        if ($lock === null) {
            return null;
        }

        return Response::error(sprintf('%s is editing this item in the admin right now: try again once they have closed it.', $lock->user?->name ?? 'Someone'));
    }
}
