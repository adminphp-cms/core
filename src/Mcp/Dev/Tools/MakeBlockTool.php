<?php

namespace AdminPhp\Mcp\Dev\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Artisan;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Creates a block for the Blocks fields, as php artisan adminphp:make:block does, its class in app/AdminPhp/Blocks and its view on the site, and returns the path of both. An existing view is kept unless forced. Then write its fields in form(), show them in the view and allow the block in a Blocks field.')]
class MakeBlockTool extends Tool
{
    protected string $name = 'make-block';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'regex:/^[A-Z][A-Za-z0-9]*$/'],
            'force' => ['nullable', 'boolean'],
        ], [
            'name.regex' => 'The name must be a class name in StudlyCase, e.g. Gallery.',
        ]);

        $exitCode = Artisan::call('adminphp:make:block', [
            'name' => $validated['name'],
            '--no-interaction' => true,
            ...(($validated['force'] ?? false) ? ['--force' => true] : []),
        ]);
        $output = trim(Artisan::output());

        return $exitCode === 0 ? Response::text($output) : Response::error($output);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Block class name, e.g. Gallery (makes GalleryBlock, stored with the type "gallery").')->required(),
            'force' => $schema->boolean()->description('Overwrite the block and its view when they exist.'),
        ];
    }
}
