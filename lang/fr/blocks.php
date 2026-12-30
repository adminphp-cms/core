<?php

/*
| Block editor of the Blocks field and its menu of blocks.
*/

return [
    'inserter' => [
        'search' => 'Chercher un bloc',
        'list' => 'Blocs',
        'no_match' => 'Aucun bloc ne correspond.',
    ],
    'editor' => [
        'none_allowed' => 'Aucun type de bloc n’est autorisé : ajoutez-en dans :method du champ Blocks.',
        'insert_here' => 'Insérer un bloc ici',
        'toolbar' => 'Bloc :title',
        'handle' => 'Glisser pour déplacer, cliquer pour les actions',
        'deleted' => 'Bloc « :title » supprimé',
        'unknown_type' => 'Type de bloc inconnu : :type',
        'add_first' => 'Écrivez ici, ou tapez / pour choisir un bloc',
        'add_another' => 'Écrivez ici, ou tapez / pour choisir un bloc',
        'add' => 'Ajouter un bloc',
        'settings' => 'Bloc : :title',
    ],
    'types' => [
        'text' => [
            'title' => 'Texte',
            'description' => 'Paragraphes, titres et listes',
            'body' => 'Texte',
        ],
        'image' => [
            'title' => 'Image',
            'description' => 'Une photo et sa légende',
            'image' => 'Image',
            'alt' => 'Texte alternatif',
            'alt_note' => 'Décrit l’image aux personnes qui ne la voient pas.',
            'caption' => 'Légende',
        ],
        'quote' => [
            'title' => 'Citation',
            'description' => 'Une phrase et son auteur',
            'quote' => 'Citation',
            'author' => 'Auteur',
        ],
    ],
];
