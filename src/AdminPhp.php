<?php

namespace AdminPhp;

use AdminPhp\Auth\PasswordMark;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use AdminPhp\Modules\Module;
use AdminPhp\Settings\Settings;
use AdminPhp\Settings\SettingsStore;
use Closure;
use Composer\InstalledVersions;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use RuntimeException;

class AdminPhp
{
    /** Password broker of "forgotten password" links. */
    public const PASSWORD_BROKER = 'adminphp_users';

    /** Password broker of invitation links, valid longer. */
    public const INVITATION_BROKER = 'adminphp_invitations';

    /** Gate ability to manage the other admin users. */
    public const MANAGE_USERS = 'adminphp.manage-users';

    /** Gate ability to edit the site settings. */
    public const MANAGE_SETTINGS = 'adminphp.manage-settings';

    /**
     * The installed version, null when Composer does not know the package.
     */
    public static function version(): ?string
    {
        return InstalledVersions::isInstalled('adminphp-cms/core')
            ? InstalledVersions::getPrettyVersion('adminphp-cms/core')
            : null;
    }

    /**
     * @var array<string, Module>
     */
    protected array $modules = [];

    /**
     * @var array<int, Closure(Module): void>
     */
    protected array $moduleRegisteredCallbacks = [];

    /**
     * @var class-string<Settings>|null
     */
    protected ?string $settingsClass = null;

    protected ?Settings $settings = null;

    /**
     * @var (Closure(Request): bool)|null
     */
    protected ?Closure $authUsing = null;

    /**
     * The access token the current request is made with, null in the admin.
     */
    protected ?AccessToken $accessToken = null;

    /**
     * Restricts the admin further than "logged in as an admin user",
     * e.g. to an IP range. Called on every request of a logged in user.
     *
     * @param  Closure(Request): bool  $callback
     */
    public function auth(Closure $callback): void
    {
        $this->authUsing = $callback;
    }

    public function check(Request $request): bool
    {
        return $this->authUsing === null || (bool) ($this->authUsing)($request);
    }

    /**
     * Whether the request is made by an admin user the admin would let in: logged in with
     * its guard and their current password, not deactivated, done with two-factor authentication, accepted by the auth()
     * callback. For the pages of the site.
     */
    public function canAccess(Request $request): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->isActive()
            && ! $user->mustTurnOnTwoFactor()
            && (! $request->hasSession() || app(PasswordMark::class)->isCurrent($request, $user))
            && (! $user->hasTwoFactor() || ($request->hasSession() && app(TwoFactor::class)->isPassed($request, $user)))
            && $this->check($request);
    }

    /**
     * Name of the session guard admin users log in with.
     */
    public function guardName(): string
    {
        return config('adminphp.guard', 'adminphp');
    }

    public function guard(): StatefulGuard
    {
        return Auth::guard($this->guardName());
    }

    /**
     * Marks what the current request does as made with an access token (an AI client
     * through the MCP server); null goes back to the admin itself.
     */
    public function actingVia(?AccessToken $accessToken): void
    {
        $this->accessToken = $accessToken;
    }

    /**
     * Name of the access token the current request is made with, null in the admin.
     */
    public function via(): ?string
    {
        return $this->accessToken?->name;
    }

    /**
     * Whether the current request only reads the content: made with an access token without writing.
     */
    public function isReadOnly(): bool
    {
        return $this->accessToken !== null && ! $this->accessToken->can_write;
    }

    /**
     * The admin user of the current request, if any.
     */
    public function user(): ?User
    {
        $user = $this->guard()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param  self::PASSWORD_BROKER|self::INVITATION_BROKER  $name
     */
    public function passwordBroker(string $name = self::PASSWORD_BROKER): PasswordBroker
    {
        return Password::broker($name);
    }

    /**
     * Script and style tags of the prebuilt admin front, read from the published Vite manifest.
     */
    public function assets(): HtmlString
    {
        $manifestPath = public_path('vendor/adminphp/.vite/manifest.json');

        if (! is_file($manifestPath)) {
            throw new RuntimeException('AdminPhp assets are not published. Run: php artisan vendor:publish --tag=adminphp-assets --force');
        }

        /** @var array{file: string, css?: array<int, string>} $entry */
        $entry = json_decode((string) file_get_contents($manifestPath), true)['resources/js/app.ts'];

        $tags = array_map(
            fn (string $css): string => sprintf('<link rel="stylesheet" href="%s">', e(asset("vendor/adminphp/{$css}"))),
            $entry['css'] ?? [],
        );

        $tags[] = sprintf('<script type="module" src="%s"></script>', e(asset("vendor/adminphp/{$entry['file']}")));

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * Registers modules and their morph map aliases.
     *
     * @param  array<int, class-string<Module>>  $moduleClasses
     */
    public function registerModules(array $moduleClasses): void
    {
        foreach ($moduleClasses as $moduleClass) {
            $this->registerModule($moduleClass);
        }
    }

    /**
     * Registers a module and its morph map alias.
     *
     * @param  class-string<Module>  $moduleClass
     */
    public function registerModule(string $moduleClass): Module
    {
        $module = new $moduleClass;

        $this->modules[$module->name()] = $module;

        Relation::morphMap([$module->name() => $module->modelClass()]);

        foreach ($this->moduleRegisteredCallbacks as $callback) {
            $callback($module);
        }

        return $module;
    }

    /**
     * Calls the callback with each module registered from now on.
     *
     * @param  Closure(Module): void  $callback
     */
    public function whenModuleRegistered(Closure $callback): void
    {
        $this->moduleRegisteredCallbacks[] = $callback;
    }

    /**
     * Registers the site settings edited on the admin's settings page.
     *
     * @param  class-string<Settings>|null  $settingsClass  null removes the settings page.
     */
    public function registerSettings(?string $settingsClass): void
    {
        $this->settingsClass = $settingsClass;
        $this->settings = null;
    }

    /**
     * The registered settings form, built on first use.
     */
    public function settingsForm(): ?Settings
    {
        if ($this->settingsClass === null) {
            return null;
        }

        if ($this->settings === null) {
            $this->settings = new $this->settingsClass;
            $this->settings->ensureSupportedFields();
        }

        return $this->settings;
    }

    /**
     * The value of a site setting, e.g. `setting('homepage')`. A translatable setting is
     * read in the given locale (the app locale by default), with the default locale as fallback.
     */
    public function setting(string $key, mixed $default = null, ?string $locale = null): mixed
    {
        return app(SettingsStore::class)->get($key, $default, $locale);
    }

    /**
     * @return array<string, Module>
     */
    public function modules(): array
    {
        return $this->modules;
    }

    public function hasModule(string $name): bool
    {
        return isset($this->modules[$name]);
    }

    public function module(string $name): Module
    {
        return $this->modules[$name]
            ?? throw new InvalidArgumentException("AdminPhp module [{$name}] is not registered.");
    }

    /**
     * Address of the form of an item in the admin, null when no module edits its model or it is
     * not saved yet. A singleton has an address before it is first saved: the form creating it.
     */
    public function editUrl(Model $item): ?string
    {
        $module = $this->moduleEditing($item);

        if ($module === null || (! $item->exists && ! $module->isSingleton())) {
            return null;
        }

        return route('adminphp.spa', $item->exists ? $module->name().'/'.$item->getKey() : $module->name());
    }

    /**
     * The module of the item's model. Its morph class only settles between several modules: the
     * application may use another alias, or refuse to give one to a model outside its morph map.
     */
    protected function moduleEditing(Model $item): ?Module
    {
        $modules = array_filter($this->modules, fn (Module $module): bool => $module->modelClass() === $item::class);

        if ($modules === []) {
            return null;
        }

        return $modules[$item->getMorphClass()] ?? reset($modules);
    }

    /**
     * @return array<int, string>
     */
    public function locales(): array
    {
        return array_values(config('adminphp.locales', ['en']));
    }

    public function defaultLocale(): string
    {
        return $this->locales()[0];
    }

    /**
     * Language of the admin interface, apart from the locales of the content.
     */
    public function interfaceLocale(): string
    {
        return config('adminphp.locale') ?: app()->getLocale();
    }

    /**
     * Translates a line of the admin interface (`messages.locked`) in its language.
     *
     * @param  array<string, string|int|float>  $replace
     */
    public function trans(string $key, array $replace = []): string
    {
        return __('adminphp::'.$key, $replace, $this->interfaceLocale());
    }

    /**
     * Translates a line of the admin interface that depends on a number (`:count files`).
     *
     * @param  array<string, string|int|float>  $replace
     */
    public function transChoice(string $key, int $count, array $replace = []): string
    {
        return trans_choice('adminphp::'.$key, $count, $replace, $this->interfaceLocale());
    }

    public function table(string $name): string
    {
        return config('adminphp.table_prefix', 'adminphp_').$name;
    }

    /**
     * Picks a value out of its translations (['fr' => …, 'en' => …]): the given locale
     * (current one by default), else the default locale, else the first filled one.
     * A value that is not a translations array is returned as is, an empty one gives null.
     */
    public function translate(mixed $value, ?string $locale = null): mixed
    {
        if ($value === []) {
            return null;
        }

        if (! is_array($value) || array_is_list($value)) {
            return $value;
        }

        $locales = array_unique([$locale ?? app()->getLocale(), $this->defaultLocale(), ...$this->locales()]);

        foreach ($locales as $candidate) {
            if (filled($value[$candidate] ?? null)) {
                return $value[$candidate];
            }
        }

        return null;
    }
}
