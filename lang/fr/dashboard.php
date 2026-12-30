<?php

return [
    'title' => 'Tableau de bord',
    'greeting' => [
        'morning' => 'Bonjour',
        'morning_named' => 'Bonjour, :name',
        'evening' => 'Bonsoir',
        'evening_named' => 'Bonsoir, :name',
    ],
    'intro' => ':date · Voici où en sont vos contenus.',
    'no_modules' => [
        'title' => 'Aucun module pour l’instant',
        'description' => 'Déclarez vos modules dans l’application avec AdminPhp::registerModules().',
    ],
    'resume' => [
        'title' => 'Reprendre où vous en étiez',
        'description' => 'Vos modifications à publier et les contenus que l’équipe n’a pas encore mis en ligne.',
        'pending' => 'À publier',
        'unpublished' => 'Jamais publié',
    ],
    'modules' => [
        'create_in' => 'Créer dans :module',
        'published' => ':count en ligne',
        'unpublished' => ':count hors ligne',
        'pending_changes' => ':count à publier',
        'empty' => 'Rien encore, lancez-vous',
        'default_description' => 'Contenus',
        'singleton' => [
            'published' => 'En ligne',
            'unpublished' => 'Hors ligne',
            'pending_changes' => 'Modifications à publier',
            'empty' => 'Pas encore créé',
        ],
    ],
    'activity' => [
        'title' => 'Activité récente',
        'description' => 'Les derniers enregistrements et publications.',
        'someone' => 'Quelqu’un',
        'published' => 'a publié',
        'saved' => 'a enregistré des modifications sur',
        'via' => 'via :name',
        'empty_title' => 'Pas encore d’activité',
        'empty_description' => 'Les enregistrements et publications de l’équipe apparaîtront ici.',
    ],
];
