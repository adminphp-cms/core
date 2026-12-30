<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\AdminPhp;
use AdminPhp\Auth\TwoFactor;
use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The access tokens the logged in user gives to AI clients, to reach the MCP server with their account.
 * A token needs no code when it is used, so making one takes a code when the user has two-factor
 * authentication.
 */
class AccessTokenController
{
    public function __construct(protected AdminPhp $adminPhp, protected TwoFactor $twoFactor) {}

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

        $user = $this->currentUser();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'days' => ['required', 'integer', Rule::in(AccessToken::LIFETIMES)],
            'canWrite' => ['required', 'boolean'],
            'code' => [$user->hasTwoFactor() ? 'required' : 'nullable', 'string'],
        ], attributes: ['name' => $this->adminPhp->trans('account.tokens.name')]);

        if ($user->hasTwoFactor()) {
            $this->twoFactor->ensureValidCode($user, $validated['code']);
        }

        $issued = AccessToken::issue($user, $validated['name'], (int) $validated['days'], (bool) $validated['canWrite']);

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
