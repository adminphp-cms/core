<?php

/*
| Emails sent to admin users.
*/

return [
    'greeting' => 'Bonjour :name,',
    'invitation' => [
        'subject' => 'Votre accès à l’administration de :app',
        'invited_by' => ':inviter vous invite à rejoindre l’administration de :app.',
        'invited' => 'Vous êtes invité à rejoindre l’administration de :app.',
        'action' => 'Choisir mon mot de passe',
        'expires' => 'Ce lien est valable :days jours.',
    ],
    'reset_password' => [
        'subject' => 'Réinitialiser votre mot de passe',
        'intro' => 'Vous avez demandé à changer le mot de passe de votre compte d’administration.',
        'action' => 'Choisir un nouveau mot de passe',
        'expires' => 'Ce lien est valable :minutes minutes.',
        'ignore' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet email : votre mot de passe ne change pas.',
    ],
];
