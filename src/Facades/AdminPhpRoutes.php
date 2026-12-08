<?php

namespace AdminPhp\Facades;

use AdminPhp\Routing\ModuleRoutes;
use Illuminate\Support\Facades\Facade;

/**
 * @method static void module(string $moduleClass)
 *
 * @see ModuleRoutes
 */
class AdminPhpRoutes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ModuleRoutes::class;
    }
}
