<?php

namespace AdminPhp\Mcp\Dev;

use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Browser;
use AdminPhp\Fields\Date;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Files;
use AdminPhp\Fields\Image;
use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\RichText;
use AdminPhp\Fields\Select;
use AdminPhp\Fields\Slug;
use AdminPhp\Fields\Text;
use AdminPhp\Fields\Toggle;

/**
 * What a developer (or their AI agent) needs to declare each field type: its class, what it
 * stores, the column its module needs in the migration and the cast on the model, its options.
 */
class FieldCatalog
{
    /**
     * Options every field has.
     *
     * @var array<string, string>
     */
    public const COMMON_METHODS = [
        'label(string $label)' => 'Label shown in the form (the name, humanized, by default).',
        'translatable()' => 'One value per locale of the admin: a jsonb column, listed in the $translatable property of the model (spatie/laravel-translatable).',
        'required()' => 'Must be filled (in the default locale when translatable).',
        'note(string $note)' => 'Help text under the field.',
        'placeholder(string $placeholder)' => 'Placeholder of an empty input.',
        'default(mixed $value)' => 'Value of a new item.',
        'inSidebar()' => 'Shown in the side column of the form instead of the main one.',
        'visibleWhen(string $field, mixed $values)' => 'Shown only while another field has one of the values (also visibleWhenFilled / visibleWhenEmpty).',
        'rules(array|Closure $rules)' => 'More Laravel validation rules; a closure receives the edited item.',
        'messages(array $messages)' => 'Validation messages by rule.',
    ];

    /**
     * @return array<string, array{class: class-string<Field>, stores: string, column: string|null, cast: string|null, methods: array<string, string>, example: string}>
     */
    public function types(): array
    {
        return [
            'text' => [
                'class' => Text::class,
                'stores' => 'A string (a number with number()).',
                'column' => "\$table->string('name') (text for multiline, jsonb when translatable)",
                'cast' => null,
                'methods' => [
                    'multiline()' => 'A textarea.',
                    'maxLength(int $maxLength)' => 'Maximum length.',
                    'email() / url() / tel()' => 'Input and validation of that kind.',
                    'number(?min, ?max, ?step)' => 'A number input.',
                ],
                'example' => "Text::make('title')->label('Title')->translatable()->required()",
            ],
            'rich-text' => [
                'class' => RichText::class,
                'stores' => 'The Tiptap JSON document of a WYSIWYG editor. Render it on the site with <x-adminphp::rich-text :content="$item->body" /> (in a block: $block->richText(\'body\')).',
                'column' => "\$table->jsonb('name')",
                'cast' => "'array' (not needed when translatable)",
                'methods' => [
                    'toolbar(array $tools)' => 'Only these tools: '.implode(', ', RichText::TOOLS).'.',
                ],
                'example' => "RichText::make('body')->label('Text')->translatable()->toolbar(['bold', 'italic', 'link'])",
            ],
            'select' => [
                'class' => Select::class,
                'stores' => 'The value of the chosen option, or a list of values with multiple().',
                'column' => "\$table->string('name')->nullable() (jsonb with multiple())",
                'cast' => "the backed enum of the options, or 'array' with multiple()",
                'methods' => [
                    'options(array|string|Closure $options)' => 'value => label, a backed enum class (labels from its label() method), or a closure returning value => label.',
                    'multiple()' => 'Several values.',
                ],
                'example' => "Select::make('category')->options(Category::class)->inSidebar()",
            ],
            'toggle' => [
                'class' => Toggle::class,
                'stores' => 'A boolean, never null.',
                'column' => "\$table->boolean('name')->default(false)",
                'cast' => "'boolean'",
                'methods' => [
                    'accepted()' => 'Must be on (terms to accept).',
                ],
                'example' => "Toggle::make('is_featured')->label('Featured')->inSidebar()",
            ],
            'date' => [
                'class' => Date::class,
                'stores' => 'A date (Y-m-d), or a moment with withTime(), in the time zone of the application.',
                'column' => "\$table->date('name')->nullable() (dateTime with withTime())",
                'cast' => "'date' (or 'datetime')",
                'methods' => [
                    'withTime()' => 'A date and a time.',
                ],
                'example' => "Date::make('starts_at')->withTime()->required()",
            ],
            'slug' => [
                'class' => Slug::class,
                'stores' => 'The address of the item, made from another field when left empty, unique (a -2, -3… suffix when taken). Not in blocks.',
                'column' => "\$table->string('slug')->unique() (jsonb when translatable, without unique)",
                'cast' => null,
                'methods' => [
                    'from(string $sourceField)' => 'Field it is made from (title by default).',
                    'prefix(string $prefix)' => 'Shown before it, e.g. /articles/.',
                    'unique(bool $isUnique)' => 'Unique by default.',
                ],
                'example' => "Slug::make('slug')->from('title')->prefix('/projects/')",
            ],
            'image' => [
                'class' => Image::class,
                'stores' => 'The id (ULID) of a media of the library. On the site: Media::find($id)?->url(\'md\'), ->srcset(), or <x-adminphp::image :media="…" />. Give it alt text with a translatable Text field next to it.',
                'column' => "\$table->ulid('name')->nullable()",
                'cast' => null,
                'methods' => [],
                'example' => "Image::make('cover')->label('Cover')->inSidebar()",
            ],
            'files' => [
                'class' => Files::class,
                'stores' => 'A list of media ids (documents to download). On the site: Media::findInOrder($ids).',
                'column' => "\$table->jsonb('name')->nullable()",
                'cast' => "'array'",
                'methods' => [
                    'max(int $max)' => 'Maximum number of files.',
                ],
                'example' => "Files::make('documents')->max(3)",
            ],
            'browser' => [
                'class' => Browser::class,
                'stores' => 'Items of other modules chosen and ordered by hand: [{type: module, id}]. On a module they are stored in the adminphp_related table (no column; read them with HasRelated::related(\'name\'), or declare a relationship with $this->relatedTo(Project::class, \'name\') for with() and whereHas()).',
                'column' => null,
                'cast' => null,
                'methods' => [
                    'modules(array $moduleClasses)' => 'Modules whose items can be chosen.',
                    'max(int $max)' => 'Maximum number of items.',
                ],
                'example' => "Browser::make('related_projects')->modules([ProjectModule::class])->max(3)",
            ],
            'repeater' => [
                'class' => Repeater::class,
                'stores' => 'A list of rows sharing the same fields: [{id, field: value…}]. Translate its fields, not the repeater.',
                'column' => "\$table->jsonb('name')->nullable()",
                'cast' => "'array'",
                'methods' => [
                    'fields(array $fields)' => 'Fields of each row (no Blocks or Slug).',
                    'min(int $min) / max(int $max)' => 'Number of rows.',
                    'itemLabel(string $fieldName)' => 'Field naming each row when collapsed.',
                    'addLabel(string $addLabel)' => 'Text of the add button.',
                ],
                'example' => "Repeater::make('faq')->fields([Text::make('question')->translatable()->required(), Text::make('answer')->translatable()->multiline()])",
            ],
            'blocks' => [
                'class' => Blocks::class,
                'stores' => 'Blocks of content in the adminphp_blocks table (model: HasBlocks; no column). Offers the text, image and quote blocks of AdminPHP by default; each other block is a class made by adminphp:make:block; on the site: $item->blocks, $block->type, $block->translated(\'field\'), ->richText(), ->media(), ->files(), ->related(). Cannot be translatable: translate the fields of the blocks.',
                'column' => null,
                'cast' => null,
                'methods' => [
                    'allow(array $blockClasses)' => 'The only blocks offered; Blocks::DEFAULTS holds those of AdminPHP.',
                ],
                'example' => "Blocks::make('content')->allow([...Blocks::DEFAULTS, GalleryBlock::class])",
            ],
        ];
    }
}
