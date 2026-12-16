<?php

namespace AdminPhp\Mcp;

use AdminPhp\Mcp\Dev\Prompts\CreateModulePrompt;
use AdminPhp\Mcp\Dev\Tools\ListFieldTypesTool;
use AdminPhp\Mcp\Dev\Tools\ListModulesTool;
use AdminPhp\Mcp\Dev\Tools\MakeBlockTool;
use AdminPhp\Mcp\Dev\Tools\MakeModuleTool;
use AdminPhp\Mcp\Tools\DescribeModuleTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * For the developer of the site and their AI agent, on their machine: the structure of the admin
 * (modules, fields, blocks) and its generators. Started by `php artisan mcp:start adminphp`.
 */
#[Name('AdminPHP dev')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
    This server helps build the AdminPHP admin of this Laravel application: its modules (a model, a
    migration and a module class declaring the form), their fields and the blocks of their content.

    list-modules shows what exists, describe-module the full form of a module, list-field-types how to
    declare each field (column, cast, options). make-module and make-block run the generators; then edit
    the generated files. The create-module prompt walks through a whole module. The content itself (items,
    media, settings) is written through the admin's own MCP server, not this one.
    TEXT)]
class AdminPhpDevServer extends Server
{
    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ListModulesTool::class,
        DescribeModuleTool::class,
        ListFieldTypesTool::class,
        MakeModuleTool::class,
        MakeBlockTool::class,
    ];

    /**
     * @var array<int, class-string<Server\Prompt>>
     */
    protected array $prompts = [
        CreateModulePrompt::class,
    ];
}
