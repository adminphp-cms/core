<?php

use AdminPhp\BlockRenderer;
use AdminPhp\Facades\AdminPhpRoutes;
use AdminPhp\Http\Controllers\ModuleController;
use AdminPhp\Models\Block;
use AdminPhp\Tests\Fixtures\Article;
use App\AdminPhp\Blocks\PhotoGalleryBlock;
use App\AdminPhp\Modules\MenuEntryModule;
use App\AdminPhp\Modules\ProjectModule;
use App\AdminPhp\Modules\RecipeModule;
use App\Models\Project;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Loads the generated model and module, and runs the generated migration.
 */
function loadGeneratedModule(string $model, string $table): void
{
    require_once app_path("Models/{$model}.php");
    require_once app_path("AdminPhp/Modules/{$model}Module.php");

    (require File::glob(database_path("migrations/*_create_{$table}_table.php"))[0])->up();
}

it('creates a working module with its model and migration', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Project', '--revisions' => true, '--translatable' => true, '--trashable' => true, '--blocks' => true])
        ->expectsOutputToContain('Module [ProjectModule] created.')
        ->assertSuccessful();

    loadGeneratedModule('Project', 'projects');
    AdminPhpRoutes::module(ProjectModule::class);
    actingAsAdmin();

    $id = $this->postJson('/admin/api/modules/project/items', ['title' => ['fr' => 'Grange']])
        ->assertCreated()
        ->assertJsonPath('data.values.slug', 'grange')
        ->json('data.id');
    $this->postJson("/admin/api/modules/project/items/{$id}/publish")->assertOk();
    $this->deleteJson("/admin/api/modules/project/items/{$id}")->assertNoContent();

    expect(Project::onlyTrashed()->find($id)?->isPublished())->toBeTrue()
        ->and(File::get(app_path('AdminPhp/Modules/ProjectModule.php')))->toContain("Blocks::make('content')->label(")->not->toContain('allow(')
        ->and(Route::getRoutes()->getByName('adminphp.api.modules.project.items.index')->getControllerClass())->toBe(ModuleController::class);
});

it('declares the module in routes/adminphp.php', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Project', '--trashable' => true])
        ->expectsOutputToContain('DECLARED')
        ->assertSuccessful();
    $this->artisan('adminphp:make:module', ['name' => 'Faq', '--trashable' => true])->assertSuccessful();

    $routes = File::get(config('adminphp.routes'));

    expect(File::exists(app_path('Http/Controllers/AdminPhp/ProjectController.php')))->toBeFalse()
        ->and($routes)->toContain("use AdminPhp\\Facades\\AdminPhpRoutes;\nuse App\\AdminPhp\\Modules\\ProjectModule;\nuse App\\AdminPhp\\Modules\\FaqModule;")
        ->and($routes)->toContain("AdminPhpRoutes::module(ProjectModule::class);\n\nAdminPhpRoutes::module(FaqModule::class);\n")
        ->and(substr_count($routes, 'use AdminPhp\\Facades\\AdminPhpRoutes;'))->toBe(1);
});

it('declares a regenerated module only once', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Project', '--trashable' => true])->assertSuccessful();

    $this->artisan('adminphp:make:module', ['name' => 'Project', '--trashable' => true, '--force' => true])
        ->expectsOutputToContain('ALREADY DECLARED')
        ->assertSuccessful();

    expect(substr_count(File::get(config('adminphp.routes')), 'AdminPhpRoutes::module(ProjectModule::class'))->toBe(1);
});

it('declares a module named like the example of the routes file', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Article', '--trashable' => true])
        ->expectsOutputToContain('DECLARED')
        ->doesntExpectOutputToContain('ALREADY DECLARED')
        ->assertSuccessful();

    expect(File::get(config('adminphp.routes')))->toContain("\nAdminPhpRoutes::module(ArticleModule::class);\n");
});

it('creates a nested module ordered by hand', function () {
    $this->artisan('adminphp:make:module', ['name' => 'MenuEntry', '--nested' => true])->assertSuccessful();

    loadGeneratedModule('MenuEntry', 'menu_entries');
    $module = new MenuEntryModule;

    expect($module->nestingDepth())->toBe(1)
        ->and($module->isSortable())->toBeTrue()
        ->and($module->isPublishable())->toBeFalse()
        ->and(Schema::hasColumns('menu_entries', ['position', 'parent_id']))->toBeTrue();
});

it('offers the base module when no option is given', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Faq'])
        ->expectsConfirmation('Create a base module (publication and address)?', 'yes')
        ->assertSuccessful();

    expect(File::get(app_path('Models/Faq.php')))->toContain('use HasPublication, HasUlids;')
        ->not->toContain('HasTranslations')
        ->not->toContain('HasRevisions')
        ->and(File::get(app_path('AdminPhp/Modules/FaqModule.php')))->toContain("Slug::make('slug')");
});

it('asks what the module does when the base one is declined', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Faq'])
        ->expectsConfirmation('Create a base module (publication and address)?', 'no')
        ->expectsChoice('What should this module be able to do?', ['revisions', 'translatable', 'trashable'], [
            'publishable' => 'Publication (online, offline, scheduling) and address',
            'revisions' => 'Revisions (draft of a live content, history of versions)',
            'translatable' => 'Translations',
            'trashable' => 'Trash',
            'sortable' => 'Manual order (drag and drop)',
            'nested' => 'Nesting (child items)',
            'blocks' => 'Content made of blocks',
        ])
        ->assertSuccessful();

    expect(File::get(app_path('Models/Faq.php')))->toContain('use HasPublication, HasRevisions, HasTranslations, HasUlids, SoftDeletes;');
});

it('creates the factory of the model on demand', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Recipe', '--publishable' => true, '--translatable' => true, '--blocks' => true, '--factory' => true])->assertSuccessful();

    loadGeneratedModule('Recipe', 'recipes');
    require_once database_path('factories/RecipeFactory.php');
    AdminPhpRoutes::module(RecipeModule::class);

    $recipe = Recipe::factory()->published()->withBlocks([['type' => 'text', 'content' => ['body' => 'Hello']]])->create();

    expect($recipe->isPublished())->toBeTrue()
        ->and($recipe->slug)->toBe(Str::slug($recipe->getTranslation('title', 'fr')))
        ->and($recipe->blocks()->count())->toBe(1)
        ->and(Recipe::factory()->create(['title' => 'Bread'])->slug)->toBe('bread');
});

it('creates no factory unless asked, and keeps an existing one', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Faq', '--no-interaction' => true])->assertSuccessful();

    expect(File::exists(database_path('factories/FaqFactory.php')))->toBeFalse()
        ->and(File::get(app_path('Models/Faq.php')))->not->toContain('HasFactory');

    File::ensureDirectoryExists(database_path('factories'));
    File::put(database_path('factories/ToolFactory.php'), '<?php // mine');

    $this->artisan('adminphp:make:module', ['name' => 'Tool', '--factory' => true, '--no-interaction' => true])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(File::get(database_path('factories/ToolFactory.php')))->toBe('<?php // mine');
});

it('generates the base module without interaction', function () {
    $this->artisan('adminphp:make:module', ['name' => 'Faq', '--no-interaction' => true])->assertSuccessful();

    expect(File::get(app_path('Models/Faq.php')))->toContain('use HasPublication, HasUlids;');
});

it('keeps an existing module unless forced', function () {
    File::ensureDirectoryExists(app_path('Models'));
    File::put(app_path('Models/Tool.php'), '<?php // mine');

    $this->artisan('adminphp:make:module', ['name' => 'Tool', '--no-interaction' => true])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(File::get(app_path('Models/Tool.php')))->toBe('<?php // mine')
        ->and(File::exists(app_path('AdminPhp/Modules/ToolModule.php')))->toBeFalse()
        ->and(File::exists(config('adminphp.routes')))->toBeFalse()
        ->and(File::glob(database_path('migrations/*_create_tools_table.php')))->toBe([]);

    $this->artisan('adminphp:make:module', ['name' => 'Tool', '--force' => true, '--no-interaction' => true])->assertSuccessful();

    expect(File::get(app_path('Models/Tool.php')))->toContain('class Tool extends Model');
});

it('creates a block', function () {
    $this->artisan('adminphp:make:block', ['name' => 'PhotoGallery'])
        ->expectsOutputToContain('stored with the type "photo-gallery"')
        ->assertSuccessful();

    require_once app_path('AdminPhp/Blocks/PhotoGalleryBlock.php');
    $block = new PhotoGalleryBlock;

    expect($block::type())->toBe('photo-gallery')
        ->and($block->title())->toBe('Photo Gallery')
        ->and(array_keys($block->fields()))->toBe(['text'])
        ->and($block->fields()['text']->isTranslatable())->toBeTrue();
});

it('creates the view of the block, which shows its field on the site', function () {
    $view = config('view.paths')[0].'/blocks/photo-gallery.blade.php';

    $this->artisan('adminphp:make:block', ['name' => 'PhotoGallery'])
        ->expectsOutputToContain(app_path('AdminPhp/Blocks/PhotoGalleryBlock.php'))
        ->expectsOutputToContain($view)
        ->expectsOutputToContain("Blocks::make('content')->allow([...Blocks::DEFAULTS, PhotoGalleryBlock::class])")
        ->doesntExpectOutputToContain('$block->type')
        ->assertSuccessful();

    $block = new Block(['type' => 'photo-gallery', 'content' => ['text' => ['fr' => 'Été & hiver']]]);

    expect(File::exists($view))->toBeTrue()
        ->and((string) app(BlockRenderer::class)->render(collect([$block]), new Article))->toContain('<div>Été &amp; hiver</div>');
});

it('creates the view of the block in the folder of the config', function () {
    config(['adminphp.blocks.views' => 'site.blocks']);

    $this->artisan('adminphp:make:block', ['name' => 'Gallery'])->assertSuccessful();

    expect(File::exists(config('view.paths')[0].'/site/blocks/gallery.blade.php'))->toBeTrue()
        ->and(File::exists(config('view.paths')[0].'/blocks/gallery.blade.php'))->toBeFalse();
});

it('creates the class but keeps an existing view unless forced', function () {
    $class = app_path('AdminPhp/Blocks/GalleryBlock.php');
    $view = config('view.paths')[0].'/blocks/gallery.blade.php';
    File::ensureDirectoryExists(dirname($view));
    File::put($view, 'mine');

    $this->artisan('adminphp:make:block', ['name' => 'Gallery'])
        ->expectsOutputToContain('already exists and was kept: use --force to overwrite it.')
        ->assertSuccessful();

    expect(File::exists($class))->toBeTrue()
        ->and(File::get($view))->toBe('mine');

    $this->artisan('adminphp:make:block', ['name' => 'Gallery', '--force' => true])
        ->doesntExpectOutputToContain('was kept')
        ->assertSuccessful();

    expect(File::get($view))->toContain("\$block->translated('text')");
});

it('writes nothing when the class of the block exists, unless forced', function () {
    $class = app_path('AdminPhp/Blocks/GalleryBlock.php');
    File::ensureDirectoryExists(dirname($class));
    File::put($class, '<?php // mine');

    $this->artisan('adminphp:make:block', ['name' => 'Gallery'])
        ->expectsOutputToContain('already exists: use --force to overwrite it.')
        ->assertFailed();

    expect(File::get($class))->toBe('<?php // mine')
        ->and(File::exists(config('view.paths')[0].'/blocks/gallery.blade.php'))->toBeFalse();
});
