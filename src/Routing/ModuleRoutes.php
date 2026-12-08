<?php

namespace AdminPhp\Routing;

use AdminPhp\AdminPhp;
use AdminPhp\Http\Controllers\ModuleController;
use AdminPhp\Modules\Module;
use Illuminate\Routing\Router;

/**
 * Declares the modules of the admin, from the application's routes/adminphp.php:
 *
 *     AdminPhpRoutes::module(ArticleModule::class);
 *
 * Every module gets its own item routes (`modules/{name}/items...`), served by ModuleController;
 * what a module does is described by its Module class. The file is read on every boot, also when
 * the routes come from the cache, to register its modules.
 */
class ModuleRoutes
{
    /** Key of the route action naming the module of the route. */
    public const MODULE_ACTION = 'adminphp_module';

    /**
     * Attributes of the route group of the module routes, kept to add the routes of modules registered later.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $groupAttributes = null;

    public function __construct(protected AdminPhp $adminPhp, protected Router $router) {}

    /**
     * Registers the module in the admin.
     *
     * @param  class-string<Module>  $moduleClass
     */
    public function module(string $moduleClass): void
    {
        $this->adminPhp->registerModule($moduleClass);
    }

    /**
     * Reads the routes file of the application, if it has one.
     */
    public function load(): void
    {
        $path = config('adminphp.routes');

        if (is_string($path) && is_file($path)) {
            require $path;
        }
    }

    /**
     * Defines the item routes of the registered modules, in the current route group,
     * and of the modules registered later (e.g. by a service provider booting after AdminPhp's).
     */
    public function defineRoutes(): void
    {
        $groupStack = $this->router->getGroupStack();
        $this->groupAttributes = end($groupStack) ?: [];

        foreach ($this->adminPhp->modules() as $module) {
            $this->itemRoutes($module->name());
        }

        $this->adminPhp->whenModuleRegistered(function (Module $module): void {
            $this->router->group($this->groupAttributes ?? [], fn () => $this->itemRoutes($module->name()));

            $this->router->getRoutes()->refreshNameLookups();
            $this->router->getRoutes()->refreshActionLookups();
        });
    }

    /**
     * The routes of the items of a module, under `modules/{name}`. Each route names its module
     * in its action (MODULE_ACTION), where ModuleController reads it.
     */
    protected function itemRoutes(string $moduleName): void
    {
        $controller = ModuleController::class;

        $this->router->prefix("modules/{$moduleName}")->name("modules.{$moduleName}.")->group(function () use ($controller, $moduleName): void {
            $routes = [
                $this->router->get('items', [$controller, 'index'])->name('items.index'),
                $this->router->post('items', [$controller, 'store'])->name('items.store'),
                $this->router->put('items/order', [$controller, 'reorder'])->name('items.order'),
                $this->router->post('preview', [$controller, 'preview'])->name('items.preview.new'),
                $this->router->post('items/{id}/preview', [$controller, 'preview'])->name('items.preview'),
                $this->router->post('items/bulk', [$controller, 'bulk'])->name('items.bulk'),
                $this->router->get('items/{id}', [$controller, 'show'])->name('items.show'),
                $this->router->put('items/{id}', [$controller, 'update'])->name('items.update'),
                $this->router->delete('items/{id}', [$controller, 'destroy'])->name('items.destroy'),
                $this->router->post('items/{id}/lock', [$controller, 'lock'])->name('items.lock.store'),
                $this->router->delete('items/{id}/lock', [$controller, 'unlock'])->name('items.lock.destroy'),
                $this->router->post('items/{id}/duplicate', [$controller, 'duplicate'])->name('items.duplicate'),
                $this->router->post('items/{id}/publish', [$controller, 'publish'])->name('items.publish'),
                $this->router->post('items/{id}/unpublish', [$controller, 'unpublish'])->name('items.unpublish'),
                $this->router->delete('items/{id}/draft', [$controller, 'discardDraft'])->name('items.draft.destroy'),
                $this->router->get('items/{id}/revisions', [$controller, 'revisions'])->name('items.revisions.index'),
                $this->router->post('items/{id}/revisions/{revision}/restore', [$controller, 'restoreRevision'])->name('items.revisions.restore'),
            ];

            foreach ($routes as $route) {
                $route->setAction([...$route->getAction(), self::MODULE_ACTION => $moduleName]);
            }
        });
    }
}
