<?php

return [
    'status' => 'Status',
    'create' => 'Create',
    'create_first' => 'Create the first one',
    'items_count' => ':count item|:count items',
    'empty_module' => [
        'title' => 'No content in :module yet',
        'description' => 'Create the first one: you can review, translate and publish it when it’s ready.',
    ],
    'views' => [
        'label' => 'Views',
        'all' => 'All',
        'published' => 'Published',
        'unpublished' => 'Offline',
        'pending' => 'To publish',
        'trash' => 'Trash',
    ],
    'filters' => [
        'all' => ':filter: all',
        'option' => ':filter: :option',
    ],
    'sort' => [
        'label' => 'Sort',
        'default' => 'Default order',
        'ascending' => ':column, ascending',
        'descending' => ':column, descending',
    ],
    'search_in' => 'Search in :module',
    'select_all' => 'Select all',
    'select_item' => 'Select :title',
    'locked_by' => ':name is editing this content',
    'badges' => [
        'trashed' => 'In trash',
        'pending' => 'To publish',
    ],
    'empty' => [
        'trash' => 'The trash is empty.',
        'no_results' => 'No results.',
        'no_results_for' => 'No results for “:search”.',
        'show_all' => 'Show all',
    ],
    'pagination' => [
        'page' => 'Page :current of :last',
        'previous' => 'Previous',
        'next' => 'Next',
    ],
    'bulk' => [
        'selected' => ':count selected|:count selected',
        'actions' => [
            'delete' => 'Delete permanently',
            'publish' => 'Publish',
            'unpublish' => 'Unpublish',
            'trash' => 'Move to trash',
        ],
        'confirm' => [
            'unpublish' => 'Take the selected items off the site?',
            'delete' => 'Permanently delete the selected items? This cannot be undone.',
        ],
        'done' => [
            'publish' => ':count published|:count published',
            'unpublish' => ':count taken off the site|:count taken off the site',
            'trash' => ':count moved to trash|:count moved to trash',
            'restore' => ':count restored|:count restored',
            'delete' => ':count permanently deleted|:count permanently deleted',
        ],
        'partially_done' => ':done, :failed to complete before publishing',
        'failed' => 'The operation failed.',
    ],
    'reorder' => [
        'saved' => 'Order saved',
        'failed' => 'The order could not be saved.',
    ],
    'tree' => [
        'drag' => 'Drag to move',
        'indent' => 'Under “:parent”',
        'indent_label' => 'Put “:title” under “:parent”',
        'outdent' => 'Out of “:parent”',
        'outdent_label' => 'Move “:title” out of “:parent”, to the top level',
    ],
];
