<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Actions\PrepareContentInput;
use AdminPhp\Actions\SaveModuleContent;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use AdminPhp\Mcp\Tools\Concerns\WritesContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Creates an item in a module. In a publishable module the item starts as a draft, not shown on the site until publish-item. Returns the item as saved, with its id.')]
class CreateItemTool extends Tool
{
    use ResolvesModules;
    use WritesContent;

    protected string $name = 'create-item';

    public function handle(Request $request, SaveModuleContent $saveModuleContent, PrepareContentInput $prepareContentInput, GetItemData $getItemData): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        if ($module->isSingleton() && $module->singletonItem() !== null) {
            return Response::error(sprintf('The module [%s] holds a single item, which exists already: change it with update-item.', $module->name()));
        }

        $values = $request->get('values');
        $item = $saveModuleContent->handle($module, $prepareContentInput->handle($module->fields(), is_array($values) ? $values : []));

        return Response::json($getItemData->handle($module, $item->fresh()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $this->moduleArgument($schema),
            'values' => $this->valuesArgument($schema),
        ];
    }
}
