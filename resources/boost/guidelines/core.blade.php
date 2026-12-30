## AdminPHP

AdminPHP (`adminphp-cms/core`) is the content admin of this application. Content is declared as PHP classes: a module (`app/AdminPhp/Modules/{Model}Module.php`) holds the form and listing of an Eloquent model, blocks (`app/AdminPhp/Blocks`) make up free-form content, and an optional settings class holds site-wide values. Modules are declared in `routes/adminphp.php`.

- Activate the `adminphp-development` skill when creating or changing modules, fields, blocks, settings, or the site pages that show their content.
- Generate with `php artisan adminphp:make:module Project --publishable --translatable` and `php artisan adminphp:make:block Gallery`, never by hand; then edit the generated files.
- Every field of a form needs its column in the migration (except `Browser` and `Blocks` fields) and, for arrays and dates, a cast on the model. Translatable fields are `jsonb` columns listed in the model's `$translatable` property.
- On the site, query publishable models with the `published()` scope, render blocks with `$item->renderBlocks()` and rich text with `<x-adminphp::rich-text :content="..." />`.
- With laravel/mcp, the `adminphp` local MCP server (`php artisan mcp:start adminphp`) lists the modules and field types and runs the generators.
