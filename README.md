# AdminPHP

[![Tests](https://github.com/adminphp-cms/core/actions/workflows/tests.yml/badge.svg)](https://github.com/adminphp-cms/core/actions/workflows/tests.yml)
[![Packagist](https://img.shields.io/packagist/v/adminphp-cms/core)](https://packagist.org/packages/adminphp-cms/core)
[![PHP](https://img.shields.io/badge/php-%5E8.3-777bb4)](composer.json)
[![Laravel](https://img.shields.io/badge/laravel-12%20%7C%2013-ff2d20)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE.md)

A content management admin for Laravel, inspired by [Twill](https://twillcms.com). You describe your
content as PHP classes (modules, fields and blocks); AdminPHP gives your editors a fast admin to write,
preview, schedule and publish it, while your site keeps rendering it with plain Eloquent and Blade.

The admin is a Vue 3 single page application shipped prebuilt with the package: there is nothing to
compile in your project.

## Features

- **Modules**: one PHP class per kind of content (articles, pages, menu links…), with its form and listing.
- **Fields**: text (also as e-mail, URL, phone or number), rich text, slug, select, toggle, date, image, files,
  repeater, browser (links to other contents) and blocks, each with its help, placeholder and default.
  Text fields can be translated in every locale of the site.
- **Block editor**: build pages from your own blocks (text, image, quote…), reorder them by drag and drop,
  and render them on the site with `{{ $item->renderBlocks() }}`.
- **Publication workflow**: online and offline contents, publication windows, a preview of unsaved
  changes rendered by your own Blade view and, when the module wants them, drafts kept apart from the
  live version and revisions you can restore.
- **Listings**: columns, filters, views, search and sort declared on the module; manual ordering and
  nested items (menus, page trees); trash, duplication and bulk actions.
- **Media library**: images and documents (PDF, office files…), responsive WebP copies of the images,
  an `<x-adminphp::image>` component for `srcset`, and usage tracking so a file in use cannot be deleted.
- **Settings**: a form for site-wide values (name, logo, social links…), read anywhere in your code.
- **Users**: admin and editor roles, email invitations, password reset, deactivation, two-factor
  authentication with recovery codes.
- **Edit locks**: while someone edits a content, others see it read-only and can take over.
- **Generators**: `adminphp:make:module` and `adminphp:make:block` scaffold your content in seconds.

## Requirements

- PHP 8.3 or later, with the `gd` (or `imagick`) and `exif` extensions
- Laravel 12 or 13
- SQLite, MySQL 8 or PostgreSQL

## Installation

To start a new site, the [starter](https://github.com/adminphp-cms/starter) comes with AdminPHP set up:
articles, pages, a menu, blocks, settings and a demo.

To add AdminPHP to an existing Laravel application, require the package and run the installer, which
publishes the config, the migrations, the `routes/adminphp.php` file and the admin assets, and runs
the migrations:

```bash
composer require adminphp-cms/core
php artisan adminphp:install
```

Create your first admin user and make uploaded images public:

```bash
php artisan adminphp:user
php artisan storage:link
```

The password takes 8 characters or more, except in the local environment (`APP_ENV=local`), where any
password will do.

The admin is now available at `/admin` (see `ADMINPHP_PATH` in `config/adminphp.php`).

## Two-factor authentication

Each user can turn it on under "My account", with an application such as 1Password or Google
Authenticator. A code is then asked after the password, also after a password reset. "Stay logged in"
saves typing it again on the same browser.

- Turning it on gives 8 recovery codes, shown once. Each replaces a code of the application once.
- A user who lost both asks an admin, who resets it from the Users page. When no admin can log in:

  ```bash
  php artisan adminphp:two-factor:reset user@example.com
  ```

- To require it, set `ADMINPHP_2FA_REQUIRED` to `admin` (administrators) or `true` (everybody), or
  `two_factor.required` in `config/adminphp.php`. Those who do not have it yet only reach the page
  turning it on, and their access tokens are refused until then. Run the migrations first.
- The access tokens of AI clients work without a code, so making one under "My account" takes a code.
  Choosing a new password after forgetting it revokes them all.
- The secret is encrypted with `APP_KEY`. If the key changes, keep the old one in
  `APP_PREVIOUS_KEYS`, or the users have to be reset with the command above.

A site installed before this feature gets the columns by running `php artisan adminphp:install --migrate`
again. Until then, everybody logs in with their password only.

## Language of the admin

The admin speaks English and French. It follows the locale of the application, or the one set in
`ADMINPHP_LOCALE` (`locale` in `config/adminphp.php`), apart from the locales of your content:

```dotenv
ADMINPHP_LOCALE=fr
```

Its screens, messages and emails come from the package's translation files. Publish them to change a
line or add a language; a line missing from a language shows in English:

```bash
php artisan vendor:publish --tag=adminphp-lang
```

## Versions

AdminPHP follows [semantic versioning](https://semver.org). Until 1.0, a minor version (0.1 → 0.2) may
change the API, so require `^0.1` to receive only the fixes and additions of 0.1. Each
[release](https://github.com/adminphp-cms/core/releases) explains what changed and how to upgrade.

## Quick start

Generate a module with its model and migration:

```bash
php artisan adminphp:make:module Project
```

Without options, it offers a base module (publication and address); declined, it asks for each feature.
They can also be given as options:

| Option | Model trait | What it does |
| --- | --- | --- |
| `--publishable` | `HasPublication` | Online, offline and scheduled contents, with an address (slug) |
| `--revisions` | `HasRevisions` | The changes of a published content wait in a draft, and its published versions can be restored (implies `--publishable`) |
| `--translatable` | `HasTranslations` | Contents translated in the locales of the admin |
| `--trashable` | `SoftDeletes` | Deleted contents go to a trash first |
| `--sortable` | `HasPosition` | Contents ordered by hand |
| `--nested` | `HasNesting` | Contents nested under others (implies `--sortable`) |
| `--blocks` | `HasBlocks` | A content made of blocks |
| `--factory` | `HasFactory` | The factory of the model, for tests and seeders |

```bash
php artisan adminphp:make:module Project --revisions --translatable --trashable --blocks
```

Without `HasRevisions`, saving a published content changes the site at once.

Describe its fields in the module class:

```php
namespace App\AdminPhp\Modules;

use App\Models\Project;
use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Image;
use AdminPhp\Fields\Slug;
use AdminPhp\Fields\Text;
use AdminPhp\Modules\Module;

class ProjectModule extends Module
{
    protected string $model = Project::class;

    protected string $icon = 'briefcase';

    protected ?string $previewView = 'projects.show';

    public function form(): array
    {
        return [
            Text::make('title')->label('Title')->translatable()->required(),
            Slug::make('slug')->label('Address')->from('title')->prefix('/projects/'),
            Image::make('cover')->label('Cover'),
            Blocks::make('content')->label('Content'),
        ];
    }
}
```

The generator declares it in `routes/adminphp.php`. Run `php artisan migrate`, and it shows up in the admin:

```php
use AdminPhp\Facades\AdminPhpRoutes;
use App\AdminPhp\Modules\ProjectModule;

AdminPhpRoutes::module(ProjectModule::class);
```

The file is read on every boot, also when the routes are cached. A module can still be registered
from code with `app(AdminPhp::class)->registerModules([ProjectModule::class])`.

The address (`Slug`) shows in the side column of the form, beside the publication. Any field can go
there with `->inSidebar()`: settings rather than content, such as a category or a cover image.

Every field takes a `note()` shown under it, a `placeholder()` shown while it is empty, and a
`default()` value for new contents (items, blocks, repeater rows, settings never saved). A text can be
of a given kind, with the matching keyboard on mobile and its validation:

```php
Text::make('email')->label('E-mail')->email()->note('Shown in the footer.'),
Text::make('website')->url()->placeholder('https://…'),
Text::make('phone')->tel(),
Text::make('rooms')->number(min: 1, max: 20, step: 1)->default(1), // Stored as a number.
```

In a block, `appearance()` draws a text close to what the site makes of it while it is written: a
`Heading`, a `Subheading`, a `Quote` or a `Caption` of `AdminPhp\Enums\TextAppearance`. The value
stays a plain text.

```php
Text::make('quote')->multiline()->appearance(TextAppearance::Quote),
Text::make('author')->appearance(TextAppearance::Caption),
```

The fields declared after the blocks (a date, documents, a FAQ) show in a card of their own, under the
page being written.

### Single contents

The home page or the "about" page is one content, not a list. Mark its module as a singleton: the
navigation then opens its form straight away. The content is created the first time it is saved, and
it can be neither duplicated nor deleted. It keeps everything else: blocks, drafts, versions, preview.

```php
class HomePageModule extends Module
{
    protected string $model = HomePage::class;

    protected string $title = 'Home page';

    protected bool $isSingleton = true;
}
```

On the site, read it with `HomePage::query()->first()` (add `->published()` for a publishable model).

### Conditional fields

A field can show only while another field of the same form, block or repeater row has a given value,
or is filled, or empty:

```php
Select::make('kind')->label('Kind')->options(['page' => 'A page', 'external' => 'An address']),
Browser::make('page')->label('Page')->modules([PageModule::class])->visibleWhen('kind', 'page'),
Text::make('url')->label('Address')->url()->required()->visibleWhen('kind', ['external']),

Toggle::make('is_event')->label('Event'),
Date::make('event_on')->label('Date')->required()->visibleWhen('is_event', true),

Text::make('website')->url(),
Text::make('website_label')->visibleWhenFilled('website'), // or visibleWhenEmpty()
```

A hidden field is not validated, so `required()` only applies while it shows, and its value is kept as
it is: showing the field again gives it back. Read the field it depends on before using its value on
the site.

### Validation

Fields validate their own value (`->required()`, the kind of a text, a `max()`…). Add Laravel rules with
`->rules([...])`, or with a closure when they depend on the edited item, null when creating one; give
messages by rule name with `->messages()`. A translatable field gets them in every locale:

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

Text::make('reference')
    ->required()
    ->rules(fn (?Model $item) => [Rule::unique('projects', 'reference')->ignore($item)])
    ->messages(['unique' => 'Another project has this reference.']),
```

Checks of several fields together go in `validateTogether()` of the module, which gives the errors by
field name. It runs once every field is valid on its own:

```php
public function validateTogether(array $values, ?Model $item): array
{
    if (isset($values['starts_on'], $values['ends_on']) && $values['ends_on'] < $values['starts_on']) {
        return ['ends_on' => 'The end must come after the start.'];
    }

    return [];
}
```

Saving a draft may send only the changed fields: check that a value is there before comparing it.

## Displaying content on your site

Your models stay regular Eloquent models:

```php
use AdminPhp\Models\Media;

$project = Project::query()->published()->where('slug', $slug)->firstOrFail();
$cover = Media::query()->find($project->cover); // An Image field stores the id of its media.
```

```blade
<h1>{{ $project->title }}</h1>

<x-adminphp::image :media="$cover" sizes="100vw" />

{{ $project->renderBlocks() }}
```

An image of the library can have a focal point: in the media library, editors click the part of the
image to keep in view, and see it in a square and a wide crop. The component sets it as
`object-position`, so an image cropped with `object-fit: cover` keeps that part, whatever the shape of
its frame. `$media->objectPosition()` gives it for your own markup (`"30% 75%"`, the center by default):

```blade
<x-adminphp::image :media="$cover" class="aspect-square w-full object-cover" />
```

After updating AdminPHP, run `php artisan adminphp:install --migrate` again: it publishes only the new
migrations, here the one adding the focal point to an existing media library, and keeps your config.

In the admin, editors type their text under the blocks, and insert the others from the "+" between two
blocks or with "/" and their name in a text ("/image"). Selecting a word shows its formatting tools. The
handle in the margin drags a block and opens its actions: move it (Alt+Shift+↑/↓), duplicate it
(⌘/Ctrl+Shift+D) or delete it. A block shows in the menu with its `$icon` (a Lucide name, such as `image` or `quote`) and
its `$description`.

A `Blocks` field offers three blocks out of the box: `TextBlock` (`body`), `ImageBlock` (`image`, `alt`,
`caption`) and `QuoteBlock` (`quote`, `author`), of `AdminPhp\Blocks`. Make your own with
`php artisan adminphp:make:block Gallery`, which creates its class and its view, and list the blocks to offer with `allow()`:

```php
Blocks::make('content')->allow([...Blocks::DEFAULTS, GalleryBlock::class]),
```

`renderBlocks()` renders each block with the view named after its type, in `resources/views/blocks`
(see `adminphp.blocks.views`). The view receives the block as `$block` and the content as `$item`:

```blade
{{-- resources/views/blocks/text.blade.php --}}
<div class="prose">{{ $block->richText('body') }}</div>

{{-- resources/views/blocks/image.blade.php --}}
<x-adminphp::image :media="$block->media('image')" :alt="$block->translated('alt')" />
```

The blocks out of the box come with a plain view, without any class. Write your own at the paths above,
or copy theirs there to change them: `php artisan vendor:publish --tag=adminphp-blocks`.

Any other block without its view shows the file to create while `APP_DEBUG` is on, and nothing in production.
When a model has several Blocks fields, name the one to render, and give other views by block type
when a place needs them: `$project->renderBlocks('sidebar', ['quote' => 'blocks.quote-small'])`.

A `RichText` field stores the JSON document of its editor. Render it as HTML, every text escaped and
only safe links kept, with `$block->richText('body')` or with the component, which takes any stored
document (a block field or a model attribute):

```blade
<x-adminphp::rich-text :content="$block->translated('body')" class="prose" />
```

A `Files` field attaches documents of the library to download (PDF, Word, Excel…), in the order chosen,
with `->max(3)` to limit them. It stores a list of media ids: cast its column to `array` on the model
(`$table->json('documents')->nullable()` in the migration), and read them in order with
`Media::findInOrder()`, or `$block->files('documents')` in a block:

```blade
<ul>
    @foreach (Media::findInOrder($project->documents) as $file)
        <li><a href="{{ $file->url() }}" download>{{ $file->name }}</a> ({{ strtoupper($file->extension()) }})</li>
    @endforeach
</ul>
```

The library takes the types of `adminphp.media.mimes` (images) and `adminphp.media.document_mimes`.

Settings are read with `app(AdminPhp::class)->setting('site_name')`.

### Contents chosen in a Browser field

`$project->related('related_projects')` gives the contents chosen in a `Browser` field, in their order,
without the ones the site may not show. The model uses the `HasRelated` trait. To eager load or query
them, declare them as a relationship, with the model and the name of the field:

```php
use AdminPhp\Concerns\HasRelated;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

public function spots(): MorphToMany
{
    return $this->relatedTo(Spot::class, 'spots');
}
```

```php
Article::query()->published()->with('spots')->get();
Article::query()->whereHas('spots', fn ($query) => $query->whereKey($spot))->get();
```

The contents that are not online are left out there too, in `whereHas()` as well, unless the relationship
is declared with `onlyPublished: false`. It is read only, and the preview shows the choices being edited.

A relationship gives one model. When a field offers several modules, such as the link of a menu, eager
load `relatedItems.related`: `related()` then makes no query.

```php
$links = MenuLink::query()->published()->with('relatedItems.related')->get();
$links->first()->related('target')->first(); // A page, an article…
```

An `Image` field stores the id of its media in its column, so a plain relationship is enough, also in the
preview. Give it another name than the column:

```php
public function coverMedia(): BelongsTo
{
    return $this->belongsTo(Media::class, 'cover');
}
```

### Edit link

`<x-adminphp::edit-link>` links a page of the site to the form of its content in the admin. Only the users
logged in to the admin see it; it shows nothing to visitors, nor for a model without a module:

```blade
<x-adminphp::edit-link :item="$project" class="edit-button" target="_blank" />
```

It comes without any style, and its content replaces the text ("Edit in the admin", in the language of
the admin). For your own markup, `app(AdminPhp::class)->editUrl($project)` gives the address, or null, and
`canAccess($request)` tells whether to show it. Leave the link out of pages cached for every visitor.

### Storing the media library on S3

The files go to the disk named in `ADMINPHP_MEDIA_DISK` (`public` by default). For Amazon S3 or a
compatible service, install the adapter first:

```bash
composer require league/flysystem-aws-s3-v3
```

Then add `visibility` to the `s3` disk of `config/filesystems.php`. The site shows the files at their
own address, and without it they are uploaded as private: the images would not load.

```php
's3' => [
    // …
    'visibility' => 'public',
    'throw' => true, // The reason of a failure goes to the logs.
],
```

The bucket must accept public ACLs. For [Exoscale](https://www.exoscale.com/object-storage/), with a
bucket `my-site` in the zone `ch-gva-2`:

```dotenv
ADMINPHP_MEDIA_DISK=s3
AWS_ACCESS_KEY_ID=…
AWS_SECRET_ACCESS_KEY=…
AWS_DEFAULT_REGION=ch-gva-2
AWS_BUCKET=my-site
AWS_ENDPOINT=https://sos-ch-gva-2.exo.io
AWS_URL=https://my-site.sos-ch-gva-2.exo.io
```

When the disk refuses a file, the editor sees an error and nothing is added to the library. A
responsive copy it refuses is left out, and the site shows the original: once the disk works, run
`php artisan adminphp:media:regenerate`. It keeps the copies it cannot make again, and ends with an
error listing these images. All failures are logged, with their reason only when the disk has
`'throw' => true`.

If a compatible service refuses the checksums that recent AWS SDKs add to every upload, set
`'request_checksum_calculation' => 'when_required'` and `'response_checksum_validation' => 'when_required'`
on the disk too.

Changing the disk applies to new files: the ones already in the library stay on theirs.

## Creating content from code

### Starting content

`Content` creates and publishes contents from a seeder or a command, with the validation of their module:

```php
use AdminPhp\Content;

$about = Content::in(PageModule::class)->once('slug')->publish([
    'title' => 'About',
    'slug' => 'about',
    'content' => [
        ['type' => 'text', 'content' => ['body' => "## Who we are\n\nA **small** studio."]],
    ],
]);

Content::in(MenuLinkModule::class)->publish(['title' => 'About', 'target' => $about]);
Content::in(PageModule::class)->create(['title' => 'Legal notice']); // Stays offline.
```

The values are the ones of the form. A rich text takes Markdown, a Browser field takes models, and a
translatable field takes one value per locale, or a single one for the default locale. `publish()` also
takes a period (`startAt`, `endAt`), and saves nothing when the content cannot be published.

`once('slug')` returns the content that already has this value, trash included, without changing it: the
seeder can run again on a live site. For a singleton, `once()` needs no field. New contents go last in a
module ordered by hand, also in a seeder using `WithoutModelEvents`.

### Factories

`AdminPhp\Factories\BuildsContent` gives a factory the states of a content of the admin. Generate one with
`adminphp:make:module Project --factory`, or add the trait to yours:

```php
use AdminPhp\Factories\BuildsContent;

class ArticleFactory extends Factory
{
    use BuildsContent;
    // …
}
```

```php
Article::factory()
    ->published() // or unpublished(), scheduled($startAt)
    ->withRelated('spots', $spots) // a Browser field: a model, several, or a factory
    ->withBlocks([['type' => 'text', 'content' => ['body' => "## The place\n\nA **great** kebab."]]])
    ->create();
```

`withBlocks()` fills the first Blocks field of the module, or the one named as second argument. The module
must be declared in `routes/adminphp.php`. The form is not validated: a test can make an incomplete content.

## Commands

| Command | Description |
| --- | --- |
| `adminphp:install` | Publish the config, migrations and admin assets, then migrate |
| `adminphp:user` | Create an admin user |
| `adminphp:two-factor:reset` | Turn off the two-factor authentication of a user who lost their phone and recovery codes |
| `adminphp:make:module` | Create a module with its model and migration, declared in `routes/adminphp.php` |
| `adminphp:make:block` | Create a block with its view |
| `adminphp:media:regenerate` | Make the responsive copies of the images again |
| `adminphp:media:sync-usages` | Record again which contents use each file of the library |

## Testing

```bash
composer install
vendor/bin/pest
```

The tests run on SQLite in memory. To run them on MySQL or PostgreSQL, set `DB_CONNECTION`, `DB_HOST`,
`DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`.

The admin front lives in `resources/js`. After changing it, rebuild the committed assets with
`npm install && npm run build`.

## License

AdminPHP is open-source software licensed under the [MIT license](LICENSE.md).
