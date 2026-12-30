<?php

/*
| Messages of the admin API: validation errors, refusals and defaults.
*/

return [
    'roles' => [
        'admin' => 'Administrateur',
        'editor' => 'Éditeur',
    ],
    'defaults' => [
        'updated_at_column' => 'Modifié',
        'settings_title' => 'Réglages',
    ],
    'session' => [
        'failed' => 'Cet email et ce mot de passe ne correspondent à aucun compte.',
        'throttled' => 'Trop de tentatives de connexion. Réessayez dans :count seconde.|Trop de tentatives de connexion. Réessayez dans :count secondes.',
    ],
    'two_factor' => [
        'required' => 'Activez la double authentification pour continuer.',
        'cannot_disable' => 'La double authentification est obligatoire sur ce site : elle ne peut pas être désactivée.',
        'token_refused' => 'Ce site exige la double authentification (two-factor authentication) : activez-la dans l’administration pour que cette clé d’accès fonctionne.',
        'wrong_code' => 'Ce code n’est pas valable. S’il vient de servir, attendez le suivant.',
        'throttled' => 'Trop de codes faux. Réessayez dans :count minute.|Trop de codes faux. Réessayez dans :count minutes.',
        'expired' => 'Trop de temps a passé. Recommencez avec votre mot de passe.',
        'changed' => 'Votre double authentification a changé entre-temps : rechargez la page.',
    ],
    'account' => [
        'wrong_current_password' => 'Le mot de passe actuel est incorrect.',
    ],
    'passwords' => [
        'link_sent' => 'Si un compte existe pour cette adresse, un lien vient de lui être envoyé.',
        'link_invalid' => 'Ce lien n’est plus valable. Demandez-en un nouveau.',
    ],
    'users' => [
        'own_role' => 'Vous ne pouvez pas changer votre propre rôle.',
        'no_pending_invitation' => 'Cette personne n’a pas d’invitation en attente.',
        'own_two_factor' => 'Gérez votre propre double authentification dans « Mon compte ».',
        'own_deactivation' => 'Vous ne pouvez pas désactiver votre propre compte.',
    ],
    'items' => [
        'locked' => ':name modifie ce contenu en ce moment : vos changements ne peuvent pas être enregistrés.',
        'someone' => 'Quelqu’un',
        'preview_failed' => 'L’aperçu n’a pas pu être affiché : :error',
        'reorder_missing' => 'Un des éléments n’existe plus : rechargez la page.',
        'reorder_parent_first' => 'Un élément doit suivre son parent.',
        'reorder_too_deep' => 'Les éléments ne peuvent pas être imbriqués sur plus de :levels niveaux.',
        'singleton_exists' => 'Ce contenu existe déjà : rechargez la page pour le modifier.',
    ],
    'media' => [
        'image_in_use' => 'Cette image est utilisée par :count contenu : retirez-la d’abord.|Cette image est utilisée par :count contenus : retirez-la d’abord.',
        'file_in_use' => 'Ce fichier est utilisé par :count contenu : retirez-le d’abord.|Ce fichier est utilisé par :count contenus : retirez-le d’abord.',
        'invalid_file' => 'Un des fichiers de :attribute n’est pas valide.',
        'duplicate_file' => ':attribute contient deux fois le même fichier.',
        'missing_file' => 'Un des fichiers de :attribute n’existe plus dans la médiathèque.',
        'not_stored' => 'Le fichier n’a pas pu être enregistré : l’espace de stockage du site l’a refusé. Réessayez, ou prévenez la personne qui gère le site.',
        'focal_point_images_only' => 'Seule une image a un point focal.',
    ],
    'blocks' => [
        'missing_view' => 'Bloc « :type » sans vue : créez resources/views/:path.blade.php',
    ],
    'site' => [
        'edit_link' => 'Modifier dans l’admin',
    ],
];
