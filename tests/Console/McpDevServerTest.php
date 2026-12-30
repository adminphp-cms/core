<?php

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Field;
use AdminPhp\Mcp\AdminPhpDevServer;
use AdminPhp\Mcp\Dev\FieldCatalog;
use AdminPhp\Mcp\Dev\Prompts\CreateModulePrompt;
use AdminPhp\Mcp\Dev\Tools\ListFieldTypesTool;
use AdminPhp\Mcp\Dev\Tools\ListModulesTool;
use AdminPhp\Mcp\Dev\Tools\MakeBlockTool;
use AdminPhp\Mcp\Dev\Tools\MakeModuleTool;
use AdminPhp\Tests\Fixtures\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('describes every field type of the package', function () {
    $types = (new FieldCatalog)->types();

    foreach (File::files(dirname(__DIR__, 2).'/src/Fields') as $file) {
        $class = 'AdminPhp\\Fields\\'.$file->getFilenameWithoutExtension();

        if ($class === Field::class) {
            continue;
        }

        $type = $class::make('name')->type();

        expect($types)->toHaveKey($type)
            ->and($types[$type]['class'])->toBe($class);
    }

    AdminPhpDevServer::tool(ListFieldTypesTool::class)
        ->assertOk()
        ->assertSee('"rich-text"')
        ->assertSee('translatable()');
});

it('lists the modules with their classes, files and features, and the settings', function () {
    app(AdminPhp::class)->registerSettings(SiteSettings::class);

    AdminPhpDevServer::tool(ListModulesTool::class)
        ->assertOk()
        ->assertSee('"name":"article"')
        ->assertSee('"class":"AdminPhp\\\\Tests\\\\Fixtures\\\\ArticleModule"')
        ->assertSee('"features":["publishable","revisions","translatable","trashable","blocks"]')
        ->assertSee('"title: text, translatable, required"')
        ->assertSee('"class":"AdminPhp\\\\Tests\\\\Fixtures\\\\SiteSettings"');
});

it('makes a module with the chosen features', function () {
    AdminPhpDevServer::tool(MakeModuleTool::class, ['name' => 'Studio', 'features' => ['translatable', 'sortable']])
        ->assertOk()
        ->assertSee('Module [StudioModule] created.');

    expect(File::get(app_path('Models/Studio.php')))->toContain('HasPosition, HasTranslations, HasUlids')
        ->and(File::exists(app_path('AdminPhp/Modules/StudioModule.php')))->toBeTrue()
        ->and(File::get(config('adminphp.routes')))->toContain('AdminPhpRoutes::module(StudioModule::class);');

    AdminPhpDevServer::tool(MakeModuleTool::class, ['name' => 'Studio'])->assertHasErrors(['already exists']);
    AdminPhpDevServer::tool(MakeModuleTool::class, ['name' => 'studios'])->assertHasErrors(['StudlyCase']);
    AdminPhpDevServer::tool(MakeModuleTool::class, ['name' => 'Kiosk', 'features' => ['flying']])->assertHasErrors();
});

it('makes a block', function () {
    AdminPhpDevServer::tool(MakeBlockTool::class, ['name' => 'Banner'])
        ->assertOk()
        ->assertSee('stored with the type "banner"')
        ->assertSee(app_path('AdminPhp/Blocks/BannerBlock.php'))
        ->assertSee(config('view.paths')[0].'/blocks/banner.blade.php');

    expect(File::exists(app_path('AdminPhp/Blocks/BannerBlock.php')))->toBeTrue()
        ->and(File::exists(config('view.paths')[0].'/blocks/banner.blade.php'))->toBeTrue();
});

it('guides the creation of a module', function () {
    AdminPhpDevServer::prompt(CreateModulePrompt::class, ['content' => 'the projects of the studio'])
        ->assertOk()
        ->assertSee('Create a module of the AdminPHP admin of this Laravel application for: the projects of the studio')
        ->assertSee('make-module');

    AdminPhpDevServer::prompt(CreateModulePrompt::class)->assertHasErrors(['Describe what the module should hold']);
});
