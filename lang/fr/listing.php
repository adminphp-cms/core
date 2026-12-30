<?php

return [
    'status' => 'Statut',
    'create' => 'Créer',
    'create_first' => 'Créer le premier',
    'items_count' => ':count élément|:count éléments',
    'empty_module' => [
        'title' => 'Aucun contenu dans :module pour l’instant',
        'description' => 'Créez le premier : vous pourrez le relire, le traduire et le publier quand il sera prêt.',
    ],
    'views' => [
        'label' => 'Vues',
        'all' => 'Tous',
        'published' => 'Publiés',
        'unpublished' => 'Hors ligne',
        'pending' => 'À publier',
        'trash' => 'Corbeille',
    ],
    'filters' => [
        'all' => ':filter : tous',
        'option' => ':filter : :option',
    ],
    'sort' => [
        'label' => 'Trier',
        'default' => 'Ordre par défaut',
        'ascending' => ':column, croissant',
        'descending' => ':column, décroissant',
    ],
    'search_in' => 'Rechercher dans :module',
    'select_all' => 'Tout sélectionner',
    'select_item' => 'Sélectionner :title',
    'locked_by' => ':name modifie ce contenu',
    'badges' => [
        'trashed' => 'À la corbeille',
        'pending' => 'À publier',
    ],
    'empty' => [
        'trash' => 'La corbeille est vide.',
        'no_results' => 'Aucun résultat.',
        'no_results_for' => 'Aucun résultat pour « :search ».',
        'show_all' => 'Tout afficher',
    ],
    'pagination' => [
        'page' => 'Page :current sur :last',
        'previous' => 'Précédente',
        'next' => 'Suivante',
    ],
    'bulk' => [
        'selected' => ':count sélectionné|:count sélectionnés',
        'actions' => [
            'delete' => 'Supprimer définitivement',
            'publish' => 'Publier',
            'unpublish' => 'Dépublier',
            'trash' => 'Mettre à la corbeille',
        ],
        'confirm' => [
            'unpublish' => 'Retirer du site les éléments sélectionnés ?',
            'delete' => 'Supprimer définitivement les éléments sélectionnés ? Cette action est irréversible.',
        ],
        'done' => [
            'publish' => ':count publié|:count publiés',
            'unpublish' => ':count retiré du site|:count retirés du site',
            'trash' => ':count mis à la corbeille|:count mis à la corbeille',
            'restore' => ':count restauré|:count restaurés',
            'delete' => ':count supprimé définitivement|:count supprimés définitivement',
        ],
        'partially_done' => ':done, :failed à compléter avant publication',
        'failed' => 'L’opération a échoué.',
    ],
    'reorder' => [
        'saved' => 'Ordre enregistré',
        'failed' => 'L’ordre n’a pas pu être enregistré.',
    ],
    'tree' => [
        'drag' => 'Glisser pour déplacer',
        'indent' => 'Sous « :parent »',
        'indent_label' => 'Placer « :title » sous « :parent »',
        'outdent' => 'Sortir de « :parent »',
        'outdent_label' => 'Sortir « :title » de « :parent », au premier niveau',
    ],
];
