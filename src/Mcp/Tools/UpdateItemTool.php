<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Actions\SaveDraft;
use AdminPhp\Mcp\PrepareContentInput;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use AdminPhp\Mcp\Tools\Concerns\WritesContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Changes fields of an item, as the admin saves them: an item not published is changed in place; a published item keeps what the site shows and gets a draft with the changes, put online by publish-item. Returns the item as edited.')]
class UpdateItemTool extends Tool
{
    use ResolvesModules;
    use WritesContent;

    protected string $name = 'update-item';

    public function handle(Request $request, SaveDraft $saveDraft, PrepareContentInput $prepareContentInput, GetItemData $getItemData): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        $item = $this->resolveItem($module, $request->get('id'));

        if ($item instanceof Response) {
            return $item;
        }

        if (($lockedError = $this->lockedError($item)) !== null) {
            return $lockedError;
        }

        $values = $request->get('values');
        $item = $saveDraft->handle($module, $item, $prepareContentInput->handle($module->fields(), is_array($values) ? $values : []));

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
            'values' => $this->valuesArgument($schema),
        ];
    }
}
