<?php

namespace AdminPhp\Mcp;

use AdminPhp\AdminPhp;
use AdminPhp\Mcp\Tools\CreateItemTool;
use AdminPhp\Mcp\Tools\DescribeModuleTool;
use AdminPhp\Mcp\Tools\GetItemTool;
use AdminPhp\Mcp\Tools\GetMediaTool;
use AdminPhp\Mcp\Tools\GetSettingsTool;
use AdminPhp\Mcp\Tools\ListItemsTool;
use AdminPhp\Mcp\Tools\ListModulesTool;
use AdminPhp\Mcp\Tools\PublishItemTool;
use AdminPhp\Mcp\Tools\SearchMediaTool;
use AdminPhp\Mcp\Tools\TrashItemTool;
use AdminPhp\Mcp\Tools\UnpublishItemTool;
use AdminPhp\Mcp\Tools\UpdateItemTool;
use AdminPhp\Mcp\Tools\UpdateSettingsTool;
use AdminPhp\Mcp\Tools\UploadMediaTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;

/**
 * The content of the admin for AI clients, read and written as the admin user of their access token.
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

    Writing works as in the admin, and depends on the features list-modules gives. In a publishable
    module, create-item saves a draft, off the site until publish-item. With revisions, update-item
    keeps what the site shows of a published item until publish-item; without them, it changes the
    site at once and asks for confirmLive. In a module that is not publishable, every item is online
    once saved. Only publish, unpublish, trash, change the site at once or change settings when the
    user asked for it. Write rich text as Markdown. To use an image from the web, add it with
    upload-media and put its id in the field.
    Changes are made as the user of the access token and appear in the activity of the admin.
    Without the writing tools, the token only reads: to write, the user makes another one with
    writing in the admin, under "My account".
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
        CreateItemTool::class,
        UpdateItemTool::class,
        PublishItemTool::class,
        UnpublishItemTool::class,
        TrashItemTool::class,
        SearchMediaTool::class,
        GetMediaTool::class,
        UploadMediaTool::class,
        GetSettingsTool::class,
        UpdateSettingsTool::class,
    ];

    /**
     * Keeps only the tools marked as read-only for an access token without writing: the others are
     * neither listed nor callable, including a tool added later without thinking of it.
     */
    protected function boot(): void
    {
        if (! app(AdminPhp::class)->isReadOnly()) {
            return;
        }

        $this->tools = array_values(array_filter(
            $this->tools,
            fn (string $tool): bool => (new ReflectionClass($tool))->getAttributes(IsReadOnly::class) !== [],
        ));
    }
}
