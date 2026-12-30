<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Actions\UnpublishItem;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Takes an item off the site: it goes back to draft, with its pending changes applied. Only do it when the user asked to.')]
class UnpublishItemTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'unpublish-item';

    public function handle(Request $request, UnpublishItem $unpublishItem, GetItemData $getItemData): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        if (! $module->isPublishable()) {
            return Response::error(sprintf('The items of the module [%s] have no publication.', $module->name()));
        }

        $item = $this->resolveItem($module, $request->get('id'));

        if ($item instanceof Response) {
            return $item;
        }

        if (($lockedError = $this->lockedError($item)) !== null) {
            return $lockedError;
        }

        $item = $unpublishItem->handle($module, $item);

        return Response::json($getItemData->handle($module, $item->fresh()));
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
