<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Gets an item of a module as edited in the admin: the value of each field (its pending draft when it has one) and its publication state.')]
class GetItemTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'get-item';

    public function handle(Request $request, GetItemData $getItemData): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        $id = $request->get('id');
        $item = is_scalar($id) ? $module->modelClass()::query()->find($id) : null;

        if ($item === null) {
            return Response::error(sprintf('The module [%s] has no item with the id [%s].', $module->name(), is_scalar($id) ? $id : ''));
        }

        return Response::json($getItemData->handle($module, $item));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $this->moduleArgument($schema),
            'id' => $schema->string()->description('Id of the item, as given by list-items.')->required(),
        ];
    }
}
