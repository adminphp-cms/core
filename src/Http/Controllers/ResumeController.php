<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\Actions\ListItemsToResume;
use AdminPhp\AdminPhp;
use Illuminate\Http\JsonResponse;

/**
 * The contents to finish, for the top of the dashboard.
 */
class ResumeController
{
    public function __invoke(AdminPhp $adminPhp, ListItemsToResume $listItemsToResume): JsonResponse
    {
        return response()->json(['data' => $listItemsToResume->handle($adminPhp->user())]);
    }
}
