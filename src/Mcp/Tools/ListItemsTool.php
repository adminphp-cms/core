<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\ListModuleItems;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the items of a module as its admin listing does, 30 per page: their id, title and listing columns. Items can be searched, filtered, narrowed to a publication view and sorted.')]
class ListItemsTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'list-items';

    public function handle(Request $request, ListModuleItems $listModuleItems): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable', 'array'],
            'view' => ['nullable', 'string', 'in:'.implode(',', ListModuleItems::VIEWS)],
            'sort' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Response::json($listModuleItems->handle($module, [
            'search' => (string) ($validated['search'] ?? ''),
            'filters' => $validated['filters'] ?? [],
            'view' => $validated['view'] ?? 'all',
            'sort' => $validated['sort'] ?? null,
            'page' => (int) ($validated['page'] ?? 1),
        ]));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $this->moduleArgument($schema),
            'search' => $schema->string()->description('Words to look for, in the searchable fields of the module (its title by default).'),
            'filters' => $schema->object()->description('Values of the listing filters of the module, by filter name, as given by describe-module (e.g. {"category": "news"}).'),
            'view' => $schema->string()->enum(ListModuleItems::VIEWS)->description('Publication view: all (default), published, unpublished, pending (unpublished changes) or trash, when the module supports it.'),
            'sort' => $schema->string()->description('A sortable column of the listing, prefixed with "-" for descending order (e.g. "-updated_at").'),
            'page' => $schema->integer()->min(1)->description('Page of results, from 1.'),
        ];
    }
}
