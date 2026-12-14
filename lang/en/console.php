<?php

/*
| Questions of the generators, and the labels they write in the generated code.
*/

return [
    'make_module' => [
        'base_question' => 'Create a base module (publication and address)?',
        'base_hint' => 'No to choose: revisions, translations, trash, order, blocks…',
        'features_question' => 'What should this module be able to do?',
        'features_hint' => 'Space to check, Enter to confirm.',
        'features' => [
            'publishable' => 'Publication (online, offline, scheduling) and address',
            'revisions' => 'Revisions (draft of a live content, history of versions)',
            'translatable' => 'Translations',
            'trashable' => 'Trash',
            'sortable' => 'Manual order (drag and drop)',
            'nested' => 'Nesting (child items)',
            'blocks' => 'Content made of blocks',
        ],
    ],
    'labels' => [
        'title' => 'Title',
        'slug' => 'Address',
        'content' => 'Content',
        'text' => 'Text',
    ],
];
