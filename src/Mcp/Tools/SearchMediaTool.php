<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\ListMedias;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Searches the media library, the latest first, 48 per page: images and documents with their id, name, address, size and how many contents use them.')]
class SearchMediaTool extends Tool
{
    protected string $name = 'search-media';

    public function handle(Request $request, ListMedias $listMedias): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'in:image,document'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Response::json($listMedias->handle([
            'search' => (string) ($validated['search'] ?? ''),
            'type' => $validated['type'] ?? null,
            'page' => (int) ($validated['page'] ?? 1),
        ]));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words to look for in the file names.'),
            'type' => $schema->string()->enum(['image', 'document'])->description('Only images, or only documents.'),
            'page' => $schema->integer()->min(1)->description('Page of results, from 1.'),
        ];
    }
}
