<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The access tokens the logged in user gives to AI clients, to reach the MCP server with their account.
 */
class AccessTokenController
{
    public function __construct(protected AdminPhp $adminPhp) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->currentUser()->accessTokens()->latest('id')->get()
                ->map(fn (AccessToken $accessToken): array => $accessToken->toAdminArray()),
        ]);
    }

    /**
     * The only response holding the token itself, which cannot be read again.
     */
    public function store(Request $request): JsonResponse
    {
        // The admin API receives its input as typed.
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : null]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'days' => ['required', 'integer', Rule::in(AccessToken::LIFETIMES)],
            'canWrite' => ['required', 'boolean'],
        ], attributes: ['name' => $this->adminPhp->trans('account.tokens.name')]);

        $issued = AccessToken::issue($this->currentUser(), $validated['name'], (int) $validated['days'], (bool) $validated['canWrite']);

        return response()->json([
            'data' => [
                'accessToken' => $issued['accessToken']->toAdminArray(),
                'plainTextToken' => $issued['plainTextToken'],
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function destroy(string $id): Response
    {
        $this->currentUser()->accessTokens()->findOrFail($id)->delete();

        return response()->noContent();
    }

    protected function currentUser(): User
    {
        return $this->adminPhp->user() ?? abort(401);
    }
}
