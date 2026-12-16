<?php

namespace AdminPhp\Mcp\Dev\Tools;

use AdminPhp\Mcp\Dev\FieldCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the field types of a module form: their class, what they store, the column they need in the migration and the cast on the model, their options and an example. Read it before writing a form.')]
class ListFieldTypesTool extends Tool
{
    protected string $name = 'list-field-types';

    public function handle(Request $request, FieldCatalog $catalog): Response
    {
        return Response::json([
            'commonMethods' => FieldCatalog::COMMON_METHODS,
            'types' => $catalog->types(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
