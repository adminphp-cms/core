<?php

/*
| Questions of the generators, and the labels they write in the generated code.
*/

return [
    'make_module' => [
        'base_question' => 'Créer un module de base (publication et adresse) ?',
        'base_hint' => 'Non pour choisir : révisions, traductions, corbeille, ordre, blocs…',
        'features_question' => 'Que doit savoir faire ce module ?',
        'features_hint' => 'Espace pour cocher, Entrée pour valider.',
        'features' => [
            'publishable' => 'Publication (en ligne, hors ligne, programmation) et adresse',
            'revisions' => 'Révisions (brouillon d’un contenu en ligne, historique des versions)',
            'translatable' => 'Traductions',
            'trashable' => 'Corbeille',
            'sortable' => 'Ordre manuel (glisser-déposer)',
            'nested' => 'Imbrication (sous-éléments)',
            'blocks' => 'Contenu en blocs',
        ],
    ],
    'labels' => [
        'title' => 'Titre',
        'slug' => 'Adresse',
        'content' => 'Contenu',
        'text' => 'Texte',
    ],
];
