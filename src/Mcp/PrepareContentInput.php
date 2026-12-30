<?php

namespace AdminPhp\Mcp;

use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\RichText;

/**
 * Reads the values an AI client sends the way the admin form would send them: a rich text
 * given as Markdown (a string, or one per locale) becomes the Tiptap document it is stored as,
 * at any depth (in a repeater or in the content of a block). Everything else is left as is.
 */
class PrepareContentInput
{
    public function __construct(protected MarkdownToRichText $markdownToRichText) {}

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function handle(array $fields, array $values): array
    {
        foreach ($fields as $name => $field) {
            if (array_key_exists($name, $values)) {
                $values[$name] = $this->value($field, $values[$name]);
            }
        }

        return $values;
    }

    protected function value(Field $field, mixed $value): mixed
    {
        return match (true) {
            $field instanceof RichText => $this->richText($field, $value),
            $field instanceof Repeater => $this->rows($value, fn (array $row): array => $this->handle($field->getFields(), $row)),
            $field instanceof Blocks => $this->rows($value, function (array $row) use ($field): array {
                $block = is_string($row['type'] ?? null) ? $field->block($row['type']) : null;

                if ($block !== null && is_array($row['content'] ?? null)) {
                    $row['content'] = $this->handle($block->fields(), $row['content']);
                }

                return $row;
            }),
            default => $value,
        };
    }

    /**
     * A Markdown string, or a value per locale whose strings are Markdown.
     */
    protected function richText(RichText $field, mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->markdownToRichText->convert($value, $field->getTools());
        }

        if (! $field->isTranslatable() || ! is_array($value) || array_key_exists('type', $value)) {
            return $value;
        }

        return array_map(
            fn (mixed $localeValue): mixed => is_string($localeValue) ? $this->markdownToRichText->convert($localeValue, $field->getTools()) : $localeValue,
            $value,
        );
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $prepareRow
     */
    protected function rows(mixed $value, callable $prepareRow): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return array_map(fn (mixed $row): mixed => is_array($row) ? $prepareRow($row) : $row, $value);
    }
}
