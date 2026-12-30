<?php

return [
    'title' => 'Dashboard',
    'greeting' => [
        'morning' => 'Hello',
        'morning_named' => 'Hello, :name',
        'evening' => 'Good evening',
        'evening_named' => 'Good evening, :name',
    ],
    'intro' => ':date · Here is where your content stands.',
    'no_modules' => [
        'title' => 'No modules yet',
        'description' => 'Declare your modules in the application with AdminPhp::registerModules().',
    ],
    'resume' => [
        'title' => 'Pick up where you left off',
        'description' => 'Your changes to publish, and the contents the team has not put online yet.',
        'pending' => 'Changes to publish',
        'unpublished' => 'Not published yet',
    ],
    'modules' => [
        'create_in' => 'Create in :module',
        'published' => ':count live',
        'unpublished' => ':count offline',
        'pending_changes' => ':count to publish',
        'empty' => 'Nothing yet, get started',
        'default_description' => 'Content',
        'singleton' => [
            'published' => 'Live',
            'unpublished' => 'Offline',
            'pending_changes' => 'Changes to publish',
            'empty' => 'Not created yet',
        ],
    ],
    'activity' => [
        'title' => 'Recent activity',
        'description' => 'The latest saves and publications.',
        'someone' => 'Someone',
        'published' => 'published',
        'saved' => 'saved changes to',
        'via' => 'via :name',
        'empty_title' => 'No activity yet',
        'empty_description' => 'Your team’s saves and publications will show up here.',
    ],
];
