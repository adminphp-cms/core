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
    'tokens_revoked' => [
        'subject' => 'Vos assistants IA ont été déconnectés',
        'intro' => 'Un nouveau mot de passe a été choisi pour votre compte d’administration de :app avec un lien « mot de passe oublié ». Par sécurité, toutes vos clés d’accès ont été révoquées.',
        'names' => 'Clés révoquées : :names.',
        'next' => 'Créez-en de nouvelles dans « Mon compte ». Si ce n’était pas vous, changez votre mot de passe, celui de votre messagerie, et prévenez un administrateur.',
    ],
    'two_factor' => [
        'not_you' => 'Si ce n’était pas vous, changez votre mot de passe et prévenez un administrateur.',
        'enabled' => [
            'subject' => 'Double authentification activée',
            'intro' => 'Votre compte d’administration de :app demande maintenant un code après le mot de passe. Gardez vos codes de secours en lieu sûr.',
        ],
        'replaced' => [
            'subject' => 'Double authentification : nouveau téléphone',
            'intro' => 'Les codes de votre compte d’administration de :app viennent maintenant d’un autre téléphone ou d’une autre application. L’ancien et vos anciens codes de secours ne fonctionnent plus.',
        ],
        'disabled' => [
            'subject' => 'Double authentification désactivée',
            'intro' => 'Votre compte d’administration de :app ne demande plus de code après le mot de passe.',
        ],
        'reset' => [
            'subject' => 'Votre double authentification a été réinitialisée',
            'intro' => 'Votre compte d’administration de :app ne demande plus de code : une personne qui gère le site l’a désactivé pour vous. Réactivez-le dans « Mon compte ».',
        ],
        'recovery_code_used' => [
            'subject' => 'Double authentification : un code de secours a servi',
            'intro' => 'Un code de secours de votre compte d’administration de :app vient de servir. Il ne fonctionnera plus.',
        ],
    ],
];
