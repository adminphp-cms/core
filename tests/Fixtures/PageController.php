<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Actions\ListModuleItems;
use AdminPhp\Http\Controllers\ModuleController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller of the page module, declared in the fixture routes/adminphp.php: tags its listing.
 */
class PageController extends ModuleController
{
    public function index(Request $request, ListModuleItems $listModuleItems): JsonResponse
    {
        return parent::index($request, $listModuleItems)->header('X-Module-Controller', $this->module()->name());
    }
}
