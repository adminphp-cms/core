<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
#[Description('Moves an item to the trash of its module: it leaves the site, and can be restored from the admin. Nothing is deleted for good. Only do it when the user asked to.')]
class TrashItemTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'trash-item';

    public function handle(Request $request): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        if (! $module->isTrashable()) {
            return Response::error(sprintf('The items of the module [%s] cannot be moved to the trash.', $module->name()));
        }

        $item = $this->resolveItem($module, $request->get('id'));

        if ($item instanceof Response) {
            return $item;
        }

        if (($lockedError = $this->lockedError($item)) !== null) {
            return $lockedError;
        }

        $item->delete();

        return Response::text(sprintf('The item [%s] of the module [%s] is in the trash.', $item->getKey(), $module->name()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $this->moduleArgument($schema),
            'id' => $this->idArgument($schema),
        ];
    }
}
