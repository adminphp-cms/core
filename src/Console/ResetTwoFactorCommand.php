<?php

namespace AdminPhp\Console;

use AdminPhp\Auth\TwoFactor;
use AdminPhp\Models\User;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'adminphp:two-factor:reset')]
class ResetTwoFactorCommand extends Command
{
    protected $signature = 'adminphp:two-factor:reset
        {email : Email of the admin user who lost their phone and their recovery codes}';

    protected $description = 'Turn off the two-factor authentication of an admin user, who logs in with their password again';

    public function handle(TwoFactor $twoFactor): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->components->error(sprintf('No admin user has the email [%s].', $this->argument('email')));

            return self::FAILURE;
        }

        if (! $user->hasTwoFactor()) {
            $this->components->info(sprintf('%s does not use two-factor authentication.', $user->email));

            return self::SUCCESS;
        }

        $twoFactor->disable($user, 'reset');

        $this->components->info(sprintf('Turned off the two-factor authentication of %s.', $user->email));

        return self::SUCCESS;
    }
}
