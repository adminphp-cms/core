<?php

namespace AdminPhp\Mcp\Dev\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Artisan;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description(<<<'TEXT'
    Creates a module of the admin, as php artisan adminphp:make:module does: its model, its migration
    and its module class with a title field, declared in routes/adminphp.php. Then add the fields to the
    migration and to the form of the module (see list-field-types), and run the migration.
    TEXT)]
class MakeModuleTool extends Tool
{
    /**
     * @var array<int, string>
     */
    public const FEATURES = ['publishable', 'revisions', 'translatable', 'trashable', 'sortable', 'nested', 'blocks'];

    protected string $name = 'make-module';

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'regex:/^[A-Z][A-Za-z0-9]*$/'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'in:'.implode(',', self::FEATURES)],
            'force' => ['nullable', 'boolean'],
        ], [
            'name.regex' => 'The name must be a model class name in StudlyCase, singular, e.g. Project.',
        ]);

        $options = ['name' => $validated['name'], '--no-interaction' => true];

        foreach ($validated['features'] ?? ['publishable'] as $feature) {
            $options["--{$feature}"] = true;
        }

        if ($validated['force'] ?? false) {
            $options['--force'] = true;
        }

        $exitCode = Artisan::call('adminphp:make:module', $options);
        $output = trim(Artisan::output());

        return $exitCode === 0 ? Response::text($output) : Response::error($output);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Model class name, singular, e.g. Project (makes Project, ProjectModule and the projects table).')->required(),
            'features' => $schema->array()->items($schema->string()->enum(self::FEATURES))->description(<<<'TEXT'
                publishable: items with their own page on the site (publication, slug, preview); revisions: changes to
                a published item wait in a draft and versions are kept; translatable: in the locales of the admin;
                trashable: a trash; sortable: ordered by hand; nested: items under others; blocks: content made of
                blocks. Default: publishable only. Pass [] for none.
                TEXT),
            'force' => $schema->boolean()->description('Overwrite the model and the module when they exist.'),
        ];
    }
}
