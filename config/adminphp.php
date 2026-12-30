<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin path and middleware
    |--------------------------------------------------------------------------
    |
    | URI prefix of the admin and the middleware applied to all its routes.
    | Admin users must log in; AdminPhp::auth() can restrict access further.
    |
    */

    'path' => env('ADMINPHP_PATH', 'admin'),

    'domain' => env('ADMINPHP_DOMAIN'),

    /*
    | Where "View site" in the admin leads. Defaults to the application URL.
    */

    'site_url' => env('ADMINPHP_SITE_URL'),

    /*
    | Language of the admin interface: its screens, messages and emails.
    | Defaults to the application locale. AdminPhp ships in English and
    | French; publish its translations (adminphp-lang) to add or change one.
    */

    'locale' => env('ADMINPHP_LOCALE'),

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Modules
    |--------------------------------------------------------------------------
    |
    | File declaring the modules of the admin:
    | AdminPhpRoutes::module(ArticleModule::class);
    | php artisan adminphp:make:module adds its module to it.
    |
    */

    'routes' => base_path('routes/adminphp.php'),

    /*
    |--------------------------------------------------------------------------
    | Authentication guard
    |--------------------------------------------------------------------------
    |
    | Admin users live in their own table and log in through this session
    | guard, apart from the users of the site. It is registered by AdminPhp
    | unless the application already defines a guard with this name.
    |
    */

    'guard' => 'adminphp',

    /*
    |--------------------------------------------------------------------------
    | Passwords
    |--------------------------------------------------------------------------
    |
    | How long, in minutes, a "forgotten password" link and an invitation
    | link stay valid. Both use the adminphp_password_reset_tokens table.
    |
    */

    'passwords' => [
        'reset_expire' => 60,
        'invitation_expire' => 60 * 24 * 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Two-factor authentication
    |--------------------------------------------------------------------------
    |
    | Each admin user may turn it on under "My account". Who must: nobody
    | (false), the administrators ('admin') or everybody (true). Until
    | they do, they only reach the page for it and their access tokens are refused.
    |
    */

    'two_factor' => [
        'required' => env('ADMINPHP_2FA_REQUIRED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | Locales available for translatable content. The first one is the
    | default locale: required translatable fields must be filled in it.
    |
    */

    'locales' => ['fr', 'en'],

    /*
    |--------------------------------------------------------------------------
    | Table prefix
    |--------------------------------------------------------------------------
    |
    | Prefix applied to every table owned by AdminPhp, to avoid collisions
    | with the tables of the host application.
    |
    */

    'table_prefix' => 'adminphp_',

    /*
    |--------------------------------------------------------------------------
    | Media library
    |--------------------------------------------------------------------------
    |
    | Where uploaded images are stored, and what is accepted. The disk must be
    | public for images to show on the site (run php artisan storage:link
    | with the "public" disk). max_size is in kilobytes. SVG is not accepted
    | on purpose: it can carry scripts. Documents are the other files the
    | library takes, for Files fields (downloads on the site).
    |
    */

    'media' => [
        'disk' => env('ADMINPHP_MEDIA_DISK', 'public'),
        'directory' => 'adminphp',
        'max_size' => 10240,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'],
        'document_mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'zip'],

        /*
        | Smaller copies made of every uploaded image, by name => width in px, for
        | responsive images on the site ($media->url('md'), $media->srcset(),
        | <x-adminphp::image>). An image is never enlarged: sizes wider than the
        | original are skipped. Run php artisan adminphp:media:regenerate after
        | changing them. GIFs (maybe animated) keep only their original.
        */

        'sizes' => [
            'sm' => 480,
            'md' => 960,
            'lg' => 1600,
            'xl' => 2400,
        ],

        'variant_format' => 'webp',
        'variant_quality' => 80,

        // "gd" or "imagick".
        'driver' => env('ADMINPHP_IMAGE_DRIVER', 'gd'),

        // Queue connection used to make the copies (null: the default one).
        'queue' => env('ADMINPHP_MEDIA_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Edit locks
    |--------------------------------------------------------------------------
    |
    | While someone edits an item, others see it read-only and may take over.
    | The admin renews the lock every 30 seconds; a lock not renewed for
    | `ttl` seconds (a closed tab, a lost connection) is released.
    |
    */

    'locks' => [
        'ttl' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Blocks
    |--------------------------------------------------------------------------
    |
    | $item->renderBlocks() renders each block with the view named after its
    | type in this folder of resources/views: blocks.text for a text block. The text,
    | image and quote blocks have a view of their own until you write yours.
    |
    */

    'blocks' => [
        'views' => 'blocks',
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP server
    |--------------------------------------------------------------------------
    |
    | With laravel/mcp installed, AI clients (Claude, Codex, Le Chat…) reach the
    | content of the admin at {path}/{mcp.path}, e.g. /admin/mcp. They act as
    | an admin user, with an access token this user makes under "My account"
    | (or `php artisan adminphp:token`): it expires, and only reads by default.
    |
    */

    'mcp' => [
        'enabled' => env('ADMINPHP_MCP', true),
        'path' => 'mcp',
        'middleware' => ['throttle:60,1'],

        // A second server, for the developer's AI agent: the modules, fields and generators of the
        // admin, started on their machine by `php artisan mcp:start adminphp`. Local environment only.
        'dev_server' => env('ADMINPHP_MCP_DEV', env('APP_ENV') === 'local'),
    ],

];
