<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\StoreMediaFromUrl;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsOpenWorld]
#[Description('Adds an image or a document found at a public URL to the media library. Returns the media, whose id goes in an image or file field.')]
class UploadMediaTool extends Tool
{
    protected string $name = 'upload-media';

    public function handle(Request $request, StoreMediaFromUrl $storeMediaFromUrl): Response
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $media = $storeMediaFromUrl->handle($validated['url'], $validated['name'] ?? null);

        return Response::json($media->toAdminArray());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('Public http(s) URL of the file.')->required(),
            'name' => $schema->string()->description('Name of the file in the library, with its extension (the end of the URL by default).'),
        ];
    }
}
