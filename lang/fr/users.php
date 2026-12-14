<?php

return [
    'title' => 'Utilisateurs',
    'roles' => [
        'editor' => 'Éditeur',
        'admin' => 'Administrateur',
    ],
    'index' => [
        'description' => 'Les personnes qui ont accès à l’administration, et ce qu’elles peuvent y faire.',
        'invite' => 'Inviter',
        'count' => ':count utilisateur|:count utilisateurs',
        'search_label' => 'Rechercher un utilisateur',
        'columns' => [
            'role' => 'Rôle',
            'status' => 'Statut',
            'last_login' => 'Dernière connexion',
        ],
        'you' => 'Vous',
        'never' => 'Jamais',
        'no_match' => 'Aucun résultat pour « :search ».',
    ],
    'statuses' => [
        'active' => 'Actif',
        'invited' => 'Invitation envoyée',
        'deactivated' => 'Désactivé',
    ],
    'dialog' => [
        'title_invite' => 'Inviter un utilisateur',
        'title_edit' => 'Modifier l’utilisateur',
        'lead_invite' => 'La personne reçoit un email avec un lien pour choisir son mot de passe. Le lien est valable 7 jours.',
        'role' => 'Rôle',
        'own_role_hint' => 'Vous ne pouvez pas changer votre propre rôle.',
        'role_descriptions' => [
            'editor' => 'Crée, modifie et publie les contenus.',
            'admin' => 'Comme un éditeur, et gère les utilisateurs.',
        ],
        'resend_invitation' => 'Renvoyer l’invitation',
        'send_invitation' => 'Envoyer l’invitation',
        'reactivate' => 'Réactiver',
        'deactivate' => 'Désactiver',
        'save_failed' => 'L’enregistrement a échoué. Réessayez.',
        'invitation_sent' => 'Invitation envoyée à :email',
        'invitation_resent' => 'Invitation renvoyée à :email',
        'saved' => 'Modifications enregistrées',
        'activated' => ':name peut de nouveau se connecter',
        'deactivated' => ':name ne peut plus se connecter',
    ],
];
