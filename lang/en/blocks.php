<?php

/*
| Block editor of the Blocks field and its menu of blocks.
*/

return [
    'inserter' => [
        'search' => 'Search for a block',
        'list' => 'Blocks',
        'no_match' => 'No block matches.',
    ],
    'editor' => [
        'none_allowed' => 'No block type is allowed: add some in :method of the Blocks field.',
        'insert_here' => 'Insert a block here',
        'toolbar' => ':title block',
        'handle' => 'Drag to move, click for the actions',
        'deleted' => '“:title” block deleted',
        'unknown_type' => 'Unknown block type: :type',
        'add_first' => 'Write here, or type / to choose a block',
        'add_another' => 'Write here, or type / to choose a block',
        'add' => 'Add a block',
        'settings' => 'Block: :title',
    ],
    'types' => [
        'text' => [
            'title' => 'Text',
            'description' => 'Paragraphs, headings and lists',
            'body' => 'Text',
        ],
        'image' => [
            'title' => 'Image',
            'description' => 'A photo and its caption',
            'image' => 'Image',
            'alt' => 'Alternative text',
            'alt_note' => 'Describes the image to people who cannot see it.',
            'caption' => 'Caption',
        ],
        'quote' => [
            'title' => 'Quote',
            'description' => 'A sentence and who said it',
            'quote' => 'Quote',
            'author' => 'Author',
        ],
    ],
];
