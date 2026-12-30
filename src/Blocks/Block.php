<?php

namespace AdminPhp\Blocks;

use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Slug;
use AdminPhp\Models\Block as BlockModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

abstract class Block
{
    protected string $title = '';

    /**
     * Shown under the title in the menu of blocks, e.g. "Photo avec légende".
     */
    protected string $description = '';

    /**
     * Lucide icon of the block in the editor, among those the admin bundles (see resources/js/icons.ts).
     */
    protected string $icon = 'square';

    /**
     * Version of the content schema, stored with each block to allow content migrations.
     */
    protected int $version = 1;

    /**
     * View of the block on the site when the application has none for its type.
     */
    protected ?string $view = null;

    /**
     * @return array<int, Field>
     */
    abstract public function form(): array;

    /**
     * Identifier stored in the `type` column, derived from the class name (QuoteBlock => quote).
     */
    public static function type(): string
    {
        return Str::kebab(Str::replaceEnd('Block', '', class_basename(static::class)));
    }

    /**
     * More variables for the view of the block on the site, next to $block and $item: data to
     * prepare in PHP rather than in Blade (a query, a formatted value…). Also called in the preview.
     *
     * @return array<string, mixed>
     */
    public function viewData(BlockModel $block, Model $item): array
    {
        return [];
    }

    public function title(): string
    {
        return $this->title !== '' ? $this->title : Str::headline(static::type());
    }

    public function description(): string
    {
        return $this->description;
    }

    public function icon(): string
    {
        return $this->icon;
    }

    public function view(): ?string
    {
        return $this->view;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * @return array<string, Field>
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->form() as $field) {
            if ($field instanceof Blocks || $field instanceof Slug) {
                throw new LogicException(sprintf('Block [%s] cannot contain a %s field.', static::class, class_basename($field)));
            }

            $fields[$field->name] = $field;
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(string $path, array $content, ?Model $item = null): array
    {
        $rules = [];

        foreach ($this->fields() as $name => $field) {
            if ($field->isVisibleAmong($content)) {
                $rules = [...$rules, ...$field->validationRules("{$path}.{$name}", $content[$name] ?? null, $item)];
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    public function validationAttributes(string $path, array $content): array
    {
        $attributes = [];

        foreach ($this->fields() as $name => $field) {
            $attributes = [...$attributes, ...$field->validationAttributes("{$path}.{$name}", $content[$name] ?? null)];
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    public function validationMessages(string $path, array $content): array
    {
        $messages = [];

        foreach ($this->fields() as $name => $field) {
            $messages = [...$messages, ...$field->validationMessages("{$path}.{$name}", $content[$name] ?? null)];
        }

        return $messages;
    }

    /**
     * Keeps only the declared fields, normalized for storage.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public function dehydrate(array $content): array
    {
        $dehydrated = [];

        foreach ($this->fields() as $name => $field) {
            $dehydrated[$name] = $field->dehydrate($content[$name] ?? null);
        }

        return $dehydrated;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSchema(): array
    {
        return [
            'type' => static::type(),
            'title' => $this->title(),
            'description' => $this->description(),
            'icon' => $this->icon(),
            'version' => $this->version,
            'fields' => array_values(array_map(fn (Field $field): array => $field->toSchema(), $this->fields())),
        ];
    }
}
