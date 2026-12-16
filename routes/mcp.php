<?php

use AdminPhp\Http\Middleware\AuthenticateAccessToken;
use AdminPhp\Mcp\AdminPhpServer;
use Laravel\Mcp\Facades\Mcp;

/*
| The MCP server of the admin, for AI clients acting as an admin user with an access token.
| Out of the "web" middleware group: no session or CSRF token, the token authenticates each request.
*/

Mcp::web(trim((string) config('adminphp.mcp.path', 'mcp'), '/'), AdminPhpServer::class)
    ->middleware([...config('adminphp.mcp.middleware', []), AuthenticateAccessToken::class])
    ->name('adminphp.mcp');
