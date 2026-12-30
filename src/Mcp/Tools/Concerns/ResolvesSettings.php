<?php

namespace AdminPhp\Mcp\Tools\Concerns;

use AdminPhp\AdminPhp;
use AdminPhp\Settings\Settings;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Response;

trait ResolvesSettings
{
    /**
     * The settings form of the admin, or an error when there is none or the user may not manage it.
     */
    protected function resolveSettings(): Settings|Response
    {
        $adminPhp = app(AdminPhp::class);
        $settings = $adminPhp->settingsForm();

        if ($settings === null) {
            return Response::error('This admin has no settings.');
        }

        if (Gate::forUser($adminPhp->user())->denies(AdminPhp::MANAGE_SETTINGS)) {
            return Response::error('Only an administrator can manage the settings: the user of this access token is an editor.');
        }

        return $settings;
    }
}
