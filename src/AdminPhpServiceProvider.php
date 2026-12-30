<?php

namespace AdminPhp;

use AdminPhp\Auth\PasswordMark;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Console\InstallCommand;
use AdminPhp\Console\MakeBlockCommand;
use AdminPhp\Console\MakeModuleCommand;
use AdminPhp\Console\RegenerateMediaCommand;
use AdminPhp\Console\ResetTwoFactorCommand;
use AdminPhp\Console\SyncMediaUsagesCommand;
use AdminPhp\Console\TokenCommand;
use AdminPhp\Console\UserCommand;
use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Mcp\AdminPhpDevServer;
use AdminPhp\Models\Block;
use AdminPhp\Models\User;
use AdminPhp\Routing\ModuleRoutes;
use AdminPhp\Settings\SettingsStore;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server as McpServer;

class AdminPhpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/adminphp.php', 'adminphp');

        $this->app->singleton(AdminPhp::class);
        $this->app->singleton(ModuleRoutes::class);
        $this->app->scoped(SettingsStore::class);

        $this->registerGuard();
    }

    public function boot(): void
    {
        Relation::morphMap(['adminphp_block' => Block::class]);

        $this->registerGates();

        $this->markSessions();

        $this->registerBlueprintMacros();

        $this->keepAdminInputUntouched();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'adminphp');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'adminphp');

        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, UserCommand::class, RegenerateMediaCommand::class, SyncMediaUsagesCommand::class, MakeModuleCommand::class, MakeBlockCommand::class, TokenCommand::class, ResetTwoFactorCommand::class]);

            if ($this->hasMcpServer() && config('adminphp.mcp.dev_server', $this->app->environment('local'))) {
                Mcp::local('adminphp', AdminPhpDevServer::class);
            }

            $this->publishes([
                __DIR__.'/../config/adminphp.php' => config_path('adminphp.php'),
            ], 'adminphp-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/adminphp'),
            ], 'adminphp-lang');

            $this->publishes([
                __DIR__.'/../resources/views/blocks' => resource_path('views/'.str_replace('.', '/', trim((string) config('adminphp.blocks.views', 'blocks'), '.'))),
            ], 'adminphp-blocks');

            // The migrations are published by adminphp:install, which skips those already there:
            // vendor:publish would copy them all again under new dates.

            $this->publishes([
                __DIR__.'/../public' => public_path('vendor/adminphp'),
            ], ['adminphp-assets', 'laravel-assets']);
        }
    }

    /**
     * Laravel trims every input string and turns empty ones into null. Rich text is sent
     * as a tree of text nodes whose leading and trailing spaces are meaningful, so the
     * admin API receives its input as typed; fields normalize their own values.
     */
    protected function keepAdminInputUntouched(): void
    {
        $isAdminApiRequest = fn (Request $request): bool => $request->is(trim((string) config('adminphp.path'), '/').'/api/*');

        TrimStrings::skipWhen($isAdminApiRequest);
        ConvertEmptyStringsToNull::skipWhen($isAdminApiRequest);
    }

    /**
     * Adds the admin session guard, its user provider and its password brokers
     * (forgotten passwords and invitations) to the auth config, unless the
     * application defines them itself.
     */
    protected function registerGuard(): void
    {
        $config = $this->app['config'];
        $guard = $config->get('adminphp.guard', 'adminphp');

        if (! $config->has('auth.providers.adminphp_users')) {
            $config->set('auth.providers.adminphp_users', ['driver' => 'eloquent', 'model' => User::class]);
        }

        if (! $config->has("auth.guards.{$guard}")) {
            $config->set("auth.guards.{$guard}", ['driver' => 'session', 'provider' => 'adminphp_users']);
        }

        $tokensTable = $config->get('adminphp.table_prefix', 'adminphp_').'password_reset_tokens';

        $brokers = [
            AdminPhp::PASSWORD_BROKER => (int) $config->get('adminphp.passwords.reset_expire', 60),
            AdminPhp::INVITATION_BROKER => (int) $config->get('adminphp.passwords.invitation_expire', 10080),
        ];

        foreach ($brokers as $broker => $expireMinutes) {
            if (! $config->has("auth.passwords.{$broker}")) {
                $config->set("auth.passwords.{$broker}", [
                    'provider' => 'adminphp_users',
                    'table' => $tokensTable,
                    'expire' => $expireMinutes,
                    'throttle' => 60,
                ]);
            }
        }
    }

    /**
     * Only admins manage the other admin users and the site settings.
     */
    protected function registerGates(): void
    {
        Gate::define(AdminPhp::MANAGE_USERS, fn (mixed $user): bool => $user instanceof User && $user->isAdmin() && $user->isActive());
        Gate::define(AdminPhp::MANAGE_SETTINGS, fn (mixed $user): bool => $user instanceof User && $user->isAdmin() && $user->isActive());
    }

    /**
     * Notes in a session opened by an admin user the password it was opened with.
     *
     * A "stay logged in" cookie is only given after the code of the two-factor authentication, and
     * dies when it is turned on: the session it opens again, on the admin or on the site, needs no
     * new code.
     */
    protected function markSessions(): void
    {
        Event::listen(function (Login $event): void {
            $adminPhp = $this->app->make(AdminPhp::class);

            $request = $this->app->make('request');

            if ($event->guard !== $adminPhp->guardName() || ! $event->user instanceof User || ! $request->hasSession()) {
                return;
            }

            $this->app->make(PasswordMark::class)->put($request, $event->user);

            if ($adminPhp->guard()->viaRemember()) {
                $this->app->make(TwoFactor::class)->markPassed($request, $event->user);
            }
        });
    }

    /**
     * `$table->publication()` adds the columns used by the HasPublication trait.
     */
    protected function registerBlueprintMacros(): void
    {
        Blueprint::macro('publication', function (): void {
            /** @var Blueprint $this */
            $this->string('status', 20)->default(PublicationStatus::Draft->value);
            $this->timestamp('published_at')->nullable();
            $this->timestamp('publish_start_at')->nullable();
            $this->timestamp('publish_end_at')->nullable();

            // Named explicitly so long table names stay under MySQL's 64 character limit.
            $this->index(['status', 'publish_start_at', 'publish_end_at'], "{$this->getTable()}_publication_index");
        });

        Blueprint::macro('position', function (): void {
            /** @var Blueprint $this */
            $this->unsignedInteger('position')->default(0);
        });

        Blueprint::macro('nesting', function (): void {
            /** @var Blueprint $this */
            // The foreign key points to the same table: Postgres needs its primary key first,
            // while a primary key declared fluently (->primary()) would only come last.
            foreach ($this->getColumns() as $column) {
                if ($column->get('primary') === true) {
                    $this->primary($column->get('name'));
                    $column->offsetUnset('primary');
                }
            }

            $this->foreignUlid('parent_id')->nullable()->constrained($this->getTable())->nullOnDelete();

            $this->index(['parent_id', 'position'], "{$this->getTable()}_tree_index");
        });
    }

    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            // The routes come from the cache, but the modules declared with them still need registering.
            $this->app->make(ModuleRoutes::class)->load();

            return;
        }

        Route::group([
            'domain' => config('adminphp.domain'),
            'prefix' => config('adminphp.path'),
            'middleware' => config('adminphp.middleware', ['web']),
            'as' => 'adminphp.',
        ], fn () => $this->loadRoutesFrom(__DIR__.'/../routes/admin.php'));

        if ($this->hasMcpServer()) {
            // No name prefix: laravel/mcp adds unnamed routes next to the server's, which would share it.
            Route::group([
                'domain' => config('adminphp.domain'),
                'prefix' => config('adminphp.path'),
            ], fn () => $this->loadRoutesFrom(__DIR__.'/../routes/mcp.php'));
        }
    }

    /**
     * The MCP server is served when laravel/mcp is installed, unless it is turned off.
     */
    protected function hasMcpServer(): bool
    {
        return (bool) config('adminphp.mcp.enabled', true) && class_exists(McpServer::class);
    }
}
