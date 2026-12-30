<?php

namespace AdminPhp\Console;

use AdminPhp\Models\AccessToken;
use AdminPhp\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'adminphp:token')]
class TokenCommand extends Command
{
    protected $signature = 'adminphp:token
        {email : Email of the admin user the token acts as}
        {--name=MCP : What the token is for, e.g. the MCP client using it}
        {--days=90 : How long the token lasts: 30, 90 or 365 days}
        {--write : Let the token change the content, not only read it}
        {--revoke : Delete the tokens of the user instead (only those with --name when given)}';

    protected $description = 'Create an access token for an admin user, e.g. for an MCP client, or revoke their tokens';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->components->error(sprintf('No admin user has the email [%s].', $this->argument('email')));

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $deleted = $user->accessTokens()
                ->when($this->input->hasParameterOption('--name'), fn ($query) => $query->where('name', $this->option('name')))
                ->delete();

            $this->components->info(sprintf('Revoked %d token(s) of %s.', $deleted, $user->email));

            return self::SUCCESS;
        }

        if (! $user->isActive()) {
            $this->components->error(sprintf('%s is deactivated: activate the account first.', $user->email));

            return self::FAILURE;
        }

        $days = (int) $this->option('days');

        if (! in_array($days, AccessToken::LIFETIMES, true)) {
            $this->components->error(sprintf('A token lasts %s days.', implode(', ', AccessToken::LIFETIMES)));

            return self::FAILURE;
        }

        ['accessToken' => $accessToken, 'plainTextToken' => $plainTextToken] = AccessToken::issue($user, (string) $this->option('name'), $days, (bool) $this->option('write'));

        $this->components->info(sprintf('Token created for %s. Copy it now, it will not be shown again:', $user->email));
        $this->line($plainTextToken);
        $this->newLine();
        if (Route::has('adminphp.mcp')) {
            $this->components->twoColumnDetail('MCP server', route('adminphp.mcp'));
        }

        $this->components->twoColumnDetail('Access', $accessToken->can_write ? 'Read and write' : 'Read only (add --write to change the content)');
        $this->components->twoColumnDetail('Expires', $accessToken->expires_at->toDateString());
        $this->components->twoColumnDetail('Header', 'Authorization: Bearer <token>');

        if ($user->mustTurnOnTwoFactor()) {
            $this->components->warn(sprintf('The token is refused until %s turns on two-factor authentication in the admin.', $user->email));
        }

        return self::SUCCESS;
    }
}
