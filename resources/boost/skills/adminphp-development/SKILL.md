---
name: adminphp-development
description: Build the AdminPHP admin of a Laravel application and the site pages that show its content, including modules, fields, blocks, settings, publication and media.
---

# AdminPHP development

## When to use this skill

Use it when creating or changing a module of the admin (`app/AdminPhp/Modules`), its model and migration, its fields, blocks (`app/AdminPhp/Blocks`) or the settings class, and when writing the routes, controllers and Blade views that show this content on the site.

## Modules

A module is a class extending `AdminPhp\Modules\Module` that names its Eloquent model and declares its form. It is declared in `routes/adminphp.php` with `AdminPhpRoutes::module(ProjectModule::class)`.

Create one with the generator: it writes the model, the migration and the module, and declares it.

```bash
php artisan adminphp:make:module Project --publishable --revisions --translatable --trashable --blocks
```

What each option gives the model:

| Option | Model trait | Migration |
| --- | --- | --- |
| `--publishable` (default) | `HasPublication` | `$table->publication()`, a `slug` column |
| `--revisions` | `HasRevisions` (drafts of published items, history) | none |
| `--translatable` | `Spatie\Translatable\HasTranslations` | `jsonb` columns |
| `--trashable` | `SoftDeletes` | `$table->softDeletes()` |
| `--sortable` | `HasPosition` | `$table->position()` |
| `--nested` | `HasNesting` | `$table->nesting()` |
| `--blocks` | `HasBlocks` | none (`adminphp_blocks` table) |
| `--factory` | `HasFactory`, with a factory using `BuildsContent` | none |

Models use ULIDs (`HasUlids`). Then add the fields to `form()` and their columns to the migration, and run `php artisan migrate`.

```php
use AdminPhp\Fields\Image;
use AdminPhp\Fields\RichText;
use AdminPhp\Fields\Select;
use AdminPhp\Fields\Slug;
use AdminPhp\Fields\Text;
use AdminPhp\Modules\Module;
use App\Models\Project;

class ProjectModule extends Module
{
    protected string $model = Project::class;

    protected string $description = 'The projects of the studio.';

    protected string $icon = 'folder';

    protected ?string $previewView = 'projects.show';

    public function form(): array
    {
        return [
            Text::make('title')->label('Title')->translatable()->required(),
            Slug::make('slug')->label('Address')->from('title')->prefix('/projects/'),
            RichText::make('summary')->label('Summary')->translatable(),
            Select::make('category')->options(Category::class)->inSidebar(),
            Image::make('cover')->label('Cover')->inSidebar(),
        ];
    }
}
```

## Fields

Every field has `label()`, `translatable()`, `required()`, `note()`, `placeholder()`, `default()`, `inSidebar()`, `visibleWhen($field, $values)`, `rules()` and `messages()`.

| Field | Stores | Column | Cast |
| --- | --- | --- | --- |
| `Text` (`multiline()`, `maxLength()`, `email()`, `url()`, `tel()`, `number()`, `appearance(TextAppearance::Quote)` for its look in a block) | string | `string` / `text` | |
| `RichText` (`toolbar([...])`) | Tiptap JSON | `jsonb` | `array` |
| `Select` (`options()`: array, backed enum or closure; `multiple()`) | value or list | `string` / `jsonb` | enum / `array` |
| `Toggle` | boolean | `boolean()->default(false)` | `boolean` |
| `Date` (`withTime()`) | date | `date` / `dateTime` | `date` / `datetime` |
| `Slug` (`from()`, `prefix()`) | unique address | `string()->unique()` | |
| `Image` | media id | `ulid()->nullable()` | |
| `Files` (`max()`) | media ids | `jsonb` | `array` |
| `Repeater` (`fields()`, `min()`, `max()`) | rows | `jsonb` | `array` |
| `Browser` (`modules()`, `max()`) | links to items of other modules | none | |
| `Blocks` (`allow()`) | blocks | none | |

- A translatable field is a `jsonb` column listed in the model's `public array $translatable`. It needs no `array` cast.
- Translate the fields inside a repeater or a block, never the repeater or the Blocks field itself.

## Blocks

A `Blocks` field offers `TextBlock` (`body`), `ImageBlock` (`image`, `alt`, `caption`) and `QuoteBlock` (`quote`, `author`) of `AdminPhp\Blocks` by default, each with a plain view. `allow()` replaces the list: keep them with `...Blocks::DEFAULTS`. Copy their views to restyle them: `php artisan vendor:publish --tag=adminphp-blocks`.

```bash
php artisan adminphp:make:block Gallery
```

A block extends `AdminPhp\Blocks\Block`, declares its fields in `form()` (no `Blocks` or `Slug`), and is stored with the type `gallery`. Allow it with `Blocks::make('content')->allow([...Blocks::DEFAULTS, GalleryBlock::class])`. The command also creates its view, `resources/views/blocks/gallery.blade.php` (folder set by `adminphp.blocks.views`), and keeps an existing one unless `--force`, which overwrites both files. Update the view when you change the fields; `renderBlocks()` picks it by type. It receives `$block` and `$item`:

```blade
<figure>
    <x-adminphp::image :media="$block->media('image')" sizes="100vw" />
    <figcaption>{{ $block->translated('caption') }}</figcaption>
</figure>
```

`$block->translated('field')`, `$block->richText('field')`, `$block->media('field')`, `$block->files('field')` and `$block->related('field')` read its values.

Prepare data in PHP rather than in the view (a query, a computed value) with `viewData()` on the block class: its array is added to the variables of the view, in the preview too.

```php
public function viewData(\AdminPhp\Models\Block $block, \Illuminate\Database\Eloquent\Model $item): array
{
    return ['projects' => Project::query()->published()->latest('published_at')->take(3)->get()];
}
```

## On the site

```php
$projects = Project::query()->published()->latest('published_at')->get();
$project = Project::query()->published()->where('slug->'.app()->getLocale(), $slug)->firstOrFail();
```

```blade
<h1>{{ $project->title }}</h1>
<x-adminphp::rich-text :content="$project->summary" class="prose" />
{{ $project->renderBlocks() }}
```

- Images: `AdminPhp\Models\Media::find($project->cover)`, then `->url('md')` or `->srcset()`, or the `<x-adminphp::image>` component. In a list, eager load it with a relationship named apart from the column: `coverMedia()` returning `$this->belongsTo(Media::class, 'cover')`.
- Files: `Media::findInOrder($project->documents)`.
- Browser fields: `$project->related('related_projects')` with the `HasRelated` trait. To use `with()` and `whereHas()`, declare a relationship: `public function relatedProjects(): MorphToMany { return $this->relatedTo(Project::class, 'related_projects'); }`. Both keep the chosen order and leave out what is not online, unless `onlyPublished: false`; the relationship is read only.
- A Browser field of several modules has no single relationship: eager load `relatedItems.related`, and `related()` makes no query.
- Previews fill both kinds of relationships with the unsaved choices: do not override `previewData()` for that.
- With `$previewView` set, the admin previews unsaved changes with that view.
- Edit link: `<x-adminphp::edit-link :item="$project" class="…" />` shows only to users logged in to the admin, and nothing for a model without a module. For other markup, use `app(AdminPhp\AdminPhp::class)->editUrl($project)` (null without a module) with `canAccess(request())`; never build the address of the admin by hand.

## Content from code

In a seeder or a command, create contents with `AdminPhp\Content` rather than `Model::create()`: it validates them with the module, writes blocks and related contents, and sets the position even with `WithoutModelEvents`.

```php
$about = Content::in(PageModule::class)->once('slug')->publish([
    'title' => 'About',
    'slug' => 'about',
    'content' => [['type' => 'text', 'content' => ['body' => '## Markdown']]],
]);
Content::in(MenuLinkModule::class)->publish(['title' => 'About', 'target' => $about]);
```

`create()` leaves it offline, `publish($values, startAt:, endAt:)` puts it online. `once('field')` returns the content already having this value (trash included) unchanged, so the seeder can run again; a singleton takes `once()`. A translatable field takes one value per locale, or a single one for the default locale.

In a factory, use the `AdminPhp\Factories\BuildsContent` trait rather than writing `relatedItems()` and `blocks()` rows or Tiptap JSON by hand:

```php
Project::factory()
    ->published() // unpublished(), scheduled($startAt)
    ->withRelated('related_projects', $projects)
    ->withBlocks([['type' => 'text', 'content' => ['body' => '## Markdown']]])
    ->create();
```

The module of the model must be declared. Factories do not validate the form.

## Settings

A class extending `AdminPhp\Settings\Settings` declares a `form()` like a module. Register it in `AppServiceProvider::boot()` with `app(AdminPhp\AdminPhp::class)->registerSettings(SiteSettings::class)`, and read a value with `app(AdminPhp\AdminPhp::class)->setting('site_name')`.

## MCP servers

With `laravel/mcp` installed:

- `php artisan mcp:start adminphp` runs the development server, in the local environment. Its tools are `list-modules`, `describe-module`, `list-field-types`, `make-module` and `make-block`, and it offers the `create-module` prompt.
- The content itself is read and written by AI clients over HTTP at `/admin/mcp`, with an access token made under "My account" or by `php artisan adminphp:token user@example.com`. A token expires (90 days by default) and only reads, unless it is made with writing (`--write`). A tool that changes nothing must carry `#[IsReadOnly]` to be offered to a read-only token.
