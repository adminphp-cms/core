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
];
