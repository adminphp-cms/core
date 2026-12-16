<?php

namespace AdminPhp\Mcp\Tools;

use AdminPhp\AdminPhp;
use AdminPhp\Mcp\Tools\Concerns\ResolvesModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Describes a module: its fields (type, label, whether required or translatable, options, nested fields), the columns and filters of its listing, and what it supports.')]
class DescribeModuleTool extends Tool
{
    use ResolvesModules;

    protected string $name = 'describe-module';

    public function handle(Request $request, AdminPhp $adminPhp): Response
    {
        $module = $this->resolveModule($request->get('module'));

        if ($module instanceof Response) {
            return $module;
        }

        return Response::json([
            ...Arr::except($module->toSchema(), ['icon']),
            'locales' => $adminPhp->locales(),
            'defaultLocale' => $adminPhp->defaultLocale(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['module' => $this->moduleArgument($schema)];
    }
}
