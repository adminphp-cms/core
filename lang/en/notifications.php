<?php

/*
| Emails sent to admin users.
*/

return [
    'greeting' => 'Hello :name,',
    'invitation' => [
        'subject' => 'Your access to the :app admin',
        'invited_by' => ':inviter invites you to join the :app admin.',
        'invited' => 'You are invited to join the :app admin.',
        'action' => 'Choose my password',
        'expires' => 'This link is valid for :days days.',
    ],
    'reset_password' => [
        'subject' => 'Reset your password',
        'intro' => 'You asked to change the password of your admin account.',
        'action' => 'Choose a new password',
        'expires' => 'This link is valid for :minutes minutes.',
        'ignore' => 'If you did not ask for this, ignore this email: your password stays the same.',
    ],
    'tokens_revoked' => [
        'subject' => 'Your AI assistants were disconnected',
        'intro' => 'A new password was chosen for your :app admin account with a “forgotten password” link. To be safe, all your access keys were revoked.',
        'names' => 'Revoked keys: :names.',
        'next' => 'Create new ones under “My account”. If it was not you, change your password and the one of your mailbox, and tell an administrator.',
    ],
    'two_factor' => [
        'not_you' => 'If it was not you, change your password and tell an administrator.',
        'enabled' => [
            'subject' => 'Two-factor authentication is on',
            'intro' => 'Your :app admin account now asks for a code after the password. Keep your recovery codes in a safe place.',
        ],
        'replaced' => [
            'subject' => 'Two-factor authentication: new phone',
            'intro' => 'The codes of your :app admin account now come from another phone or application. The former one and your former recovery codes no longer work.',
        ],
        'disabled' => [
            'subject' => 'Two-factor authentication is off',
            'intro' => 'Your :app admin account no longer asks for a code after the password.',
        ],
        'reset' => [
            'subject' => 'Your two-factor authentication was reset',
            'intro' => 'Your :app admin account no longer asks for a code: somebody who manages the site turned it off for you. Turn it on again under “My account”.',
        ],
        'recovery_code_used' => [
            'subject' => 'Two-factor authentication: a recovery code was used',
            'intro' => 'A recovery code of your :app admin account was just used. It will not work again.',
        ],
    ],
];
