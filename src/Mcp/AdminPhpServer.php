<?php

namespace AdminPhp\Mcp;

use AdminPhp\Mcp\Tools\DescribeModuleTool;
use AdminPhp\Mcp\Tools\GetItemTool;
use AdminPhp\Mcp\Tools\GetMediaTool;
use AdminPhp\Mcp\Tools\ListItemsTool;
use AdminPhp\Mcp\Tools\ListModulesTool;
use AdminPhp\Mcp\Tools\SearchMediaTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The content of the admin for AI clients, as the admin user of their access token.
 */
#[Name('AdminPHP')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
    This server gives access to the content managed in an AdminPHP admin.

    Content is organized in modules (articles, projects, pages…): call list-modules first, then
    describe-module to learn the fields of a module before reading its items. A singleton module
    holds a single item (a home page, a contact page): its id is given by list-modules.

    Translatable fields hold one value per locale, keyed by locale code ({"en": "…", "fr": "…"}).
    The first locale is the default one. Image and file fields hold media ids: get-media and
    search-media describe them. An item of a module with revisions shows its pending draft, when
    there is one, as the admin does: its publication tells whether it has unpublished changes.
    TEXT)]
class AdminPhpServer extends Server
{
    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ListModulesTool::class,
        DescribeModuleTool::class,
        ListItemsTool::class,
        GetItemTool::class,
        SearchMediaTool::class,
        GetMediaTool::class,
    ];
}
