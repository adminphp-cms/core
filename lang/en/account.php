<?php

return [
    'title' => 'My account',
    'intro' => [
        'admin' => 'Logged in as an administrator.',
        'editor' => 'Logged in as an editor.',
    ],
    'profile' => [
        'title' => 'Profile',
        'description' => 'Your name appears in the version history.',
        'current_password' => 'Current password',
        'current_password_hint' => 'Required to change the login email.',
        'saved' => 'Profile saved',
    ],
    'appearance' => [
        'title' => 'Appearance',
        'description' => 'Applies to this browser only. “System” follows your computer’s light or dark setting.',
        'theme_label' => 'Admin theme',
        'themes' => [
            'auto' => 'System',
            'light' => 'Light',
            'dark' => 'Dark',
        ],
    ],
    'password' => [
        'title' => 'Password',
        'description' => 'Your other browsers still logged in will be logged out.',
        'current' => 'Current password',
        'new' => 'New password',
        'new_hint' => '8 characters minimum.',
        'confirm' => 'Confirm new password',
        'mismatch' => 'The two passwords do not match.',
        'submit' => 'Change password',
        'saved' => 'Password changed',
    ],
];
