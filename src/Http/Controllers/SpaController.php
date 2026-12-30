<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Models\AccessToken;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

/**
 * Serves the single Blade page that boots the Vue admin.
 */
class SpaController
{
    /**
     * Translation files (lang/{locale}/{group}.php) read by the Vue admin.
     *
     * @var array<int, string>
     */
    public const INTERFACE_GROUPS = ['common', 'auth', 'account', 'users', 'dashboard', 'settings', 'listing', 'form', 'publication', 'preview', 'fields', 'blocks', 'media'];

    /**
     * The language every line falls back to when a translation lacks it.
     */
    protected const FALLBACK_LOCALE = 'en';

    public function __invoke(AdminPhp $adminPhp): View
    {
        $basePath = '/'.trim(config('adminphp.path'), '/');
        $locale = $adminPhp->interfaceLocale();

        return view('adminphp::app', [
            'config' => [
                'basePath' => $basePath,
                'apiUrl' => rtrim($basePath, '/').'/api',
                'locale' => $locale,
                'translations' => $this->interfaceTranslations($locale),
                'locales' => $adminPhp->locales(),
                'defaultLocale' => $adminPhp->defaultLocale(),
                'siteUrl' => config('adminphp.site_url') ?: url('/'),
                'mcp' => Route::has('adminphp.mcp') ? [
                    'url' => route('adminphp.mcp'),
                    'tokenLifetimes' => AccessToken::LIFETIMES,
                    'defaultTokenLifetime' => AccessToken::DEFAULT_LIFETIME,
                ] : null,
                'hasSettings' => $adminPhp->settingsForm() !== null,
            ],
        ]);
    }

    /**
     * The lines of the Vue admin in the given language, each missing one in English.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function interfaceTranslations(string $locale): array
    {
        $translations = [];

        foreach (self::INTERFACE_GROUPS as $group) {
            $fallback = __("adminphp::{$group}", [], self::FALLBACK_LOCALE);
            $lines = __("adminphp::{$group}", [], $locale);

            $translations[$group] = array_replace_recursive(
                is_array($fallback) ? $fallback : [],
                is_array($lines) ? $lines : [],
            );
        }

        return $translations;
    }
}
