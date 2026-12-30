<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\Actions\PrepareContentInput;
use AdminPhp\Actions\SyncMediaUsages;
use AdminPhp\Mcp\Tools\Concerns\ResolvesSettings;
use AdminPhp\Mcp\Tools\Concerns\WritesContent;
use AdminPhp\Settings\SettingsStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Changes settings of the site. They have no draft: the site uses them right away. For administrators only; only do it when the user asked to.')]
class UpdateSettingsTool extends Tool
{
    use ResolvesSettings;
    use WritesContent;

    protected string $name = 'update-settings';

    public function handle(Request $request, SettingsStore $store, PrepareContentInput $prepareContentInput, SyncMediaUsages $syncMediaUsages): Response
    {
        $settings = $this->resolveSettings();

        if ($settings instanceof Response) {
            return $settings;
        }

        $values = $request->get('values');
        $values = $store->save($settings, $prepareContentInput->handle($settings->fields(), is_array($values) ? $values : []));
        $syncMediaUsages->forSettings($settings);

        return Response::json(['values' => $values]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['values' => $this->valuesArgument($schema)];
    }
}
