<?php

namespace AdminPhp\Tests\Routing;

use AdminPhp\Tests\TestCase;

/**
 * Boots the admin with the fixture routes/adminphp.php, which declares the page module.
 */
abstract class ModuleRoutesTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('adminphp.routes', __DIR__.'/../Fixtures/routes/adminphp.php');
    }
}
