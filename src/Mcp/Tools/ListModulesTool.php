<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\AdminPhp;
use AdminPhp\Modules\Module;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the modules of the admin (the kinds of content, like articles or pages) with what each one supports, how many items it holds, and the locales of the content.')]
class ListModulesTool extends Tool
{
    protected string $name = 'list-modules';

    public function handle(Request $request, AdminPhp $adminPhp): Response
    {
        return Response::json([
            'locales' => $adminPhp->locales(),
            'defaultLocale' => $adminPhp->defaultLocale(),
            'modules' => array_values(array_map(fn (Module $module): array => [
                'name' => $module->name(),
                'title' => $module->title(),
                'description' => $module->description(),
                'count' => $module->modelClass()::query()->count(),
                'publishable' => $module->isPublishable(),
                'revisions' => $module->hasRevisions(),
                'trashable' => $module->isTrashable(),
                'sortable' => $module->isSortable(),
                'nestingDepth' => $module->nestingDepth(),
                'singleton' => $module->isSingleton(),
                'singletonId' => $module->isSingleton() ? $module->singletonItem()?->getKey() : null,
            ], $adminPhp->modules())),
        ]);
    }
}
