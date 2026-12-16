<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\GetItemData;
use AdminPhp\Actions\PublishItem;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Publishes an item on the site, with its pending draft. A publication window can schedule it: from publishStartAt, until publishEndAt. Only do it when the user asked to publish.')]
class PublishItemTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'publish-item';

    public function handle(Request $request, PublishItem $publishItem, GetItemData $getItemData): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        if (! $module->isPublishable()) {
            return Response::error(sprintf('The items of the module [%s] have no publication: they are online once saved.', $module->name()));
        }

        $item = $this->resolveItem($module, $request->get('id'));

        if ($item instanceof Response) {
            return $item;
        }

        if (($lockedError = $this->lockedError($item)) !== null) {
            return $lockedError;
        }

        $validated = $request->validate([
            'publishStartAt' => ['nullable', 'date'],
            'publishEndAt' => ['nullable', 'date', $request->get('publishStartAt') !== null ? 'after:publishStartAt' : 'after:now'],
        ]);

        $publishItem->handle(
            $module,
            $item,
            publishStartAt: isset($validated['publishStartAt']) ? Carbon::parse($validated['publishStartAt']) : null,
            publishEndAt: isset($validated['publishEndAt']) ? Carbon::parse($validated['publishEndAt']) : null,
        );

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
            'publishStartAt' => $schema->string()->description('When the item goes online, as an ISO 8601 date (now when left out).'),
            'publishEndAt' => $schema->string()->description('When the item goes offline, as an ISO 8601 date (never when left out).'),
        ];
    }
}
