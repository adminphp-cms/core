<?php

namespace AdminPhp\Mcp\Tools\Concerns;

use AdminPhp\AdminPhp;
use AdminPhp\Modules\Module;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
}
