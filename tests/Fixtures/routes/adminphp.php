<?php

use AdminPhp\Facades\AdminPhpRoutes;
use AdminPhp\Tests\Fixtures\PageController;
use AdminPhp\Tests\Fixtures\PageModule;

AdminPhpRoutes::module(PageModule::class, PageController::class);
