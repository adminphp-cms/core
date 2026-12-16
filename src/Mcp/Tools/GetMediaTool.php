<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\ListMediaUsages;
use AdminPhp\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Gets a media of the library (an image or a document): its address, size, dimensions, focal point, and the contents using it.')]
class GetMediaTool extends Tool
{
    protected string $name = 'get-media';

    public function handle(Request $request, ListMediaUsages $listMediaUsages): Response
    {
        $id = $request->get('id');
        $media = is_scalar($id) ? Media::query()->find($id) : null;

        if ($media === null) {
            return Response::error(sprintf('There is no media with the id [%s].', is_scalar($id) ? $id : ''));
        }

        $usages = $listMediaUsages->handle($media);

        return Response::json([...$media->toAdminArray(), 'usageCount' => count($usages), 'usages' => $usages]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Id of the media, as found in an image or file field, or given by search-media.')->required(),
        ];
    }
}
