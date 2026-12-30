<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\AdminPhp;
use AdminPhp\Mcp\Tools\Concerns\ResolvesSettings;
use AdminPhp\Settings\SettingsStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Gets the settings of the site (name, contact details, social links…): their fields, described as describe-module does, and their values. For administrators only.')]
class GetSettingsTool extends Tool
{
    use ResolvesSettings;

    protected string $name = 'get-settings';

    public function handle(Request $request, SettingsStore $store, AdminPhp $adminPhp): Response
    {
        $settings = $this->resolveSettings();

        if ($settings instanceof Response) {
            return $settings;
        }

        return Response::json([
            ...$settings->toSchema(),
            'locales' => $adminPhp->locales(),
            'values' => $store->formValues($settings),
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
