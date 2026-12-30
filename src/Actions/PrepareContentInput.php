<?php

namespace AdminPhp\Actions;

use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Browser;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Repeater;
use AdminPhp\Fields\RichText;
use AdminPhp\MarkdownToRichText;

/**
 * Reads the values written by code or by an AI client the way the admin form would send them, at
 * any depth (in a repeater or in the content of a block): a rich text given as Markdown (a string,
 * or one per locale) becomes the Tiptap document it is stored as, and the models given to a
 * Browser field become references. Everything else is left as is.
 */
class PrepareContentInput
{
    public function __construct(protected MarkdownToRichText $markdownToRichText) {}

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @param  string|null  $locale  Locale of the translatable values given without one; null leaves
     *                               them as they are, for the validation to refuse them.
     * @return array<string, mixed>
     */
    public function handle(array $fields, array $values, ?string $locale = null): array
    {
        foreach ($fields as $name => $field) {
            if (array_key_exists($name, $values)) {
                $values[$name] = $this->inLocale($field, $this->value($field, $values[$name], $locale), $locale);
            }
        }

        return $values;
    }

    protected function value(Field $field, mixed $value, ?string $locale): mixed
    {
        return match (true) {
            $field instanceof RichText => $this->richText($field, $value),
            $field instanceof Browser => $field->references($value),
            $field instanceof Repeater => $this->rows($value, fn (array $row): array => $this->handle($field->getFields(), $row, $locale)),
            $field instanceof Blocks => $this->rows($value, function (array $row) use ($field, $locale): array {
                $block = is_string($row['type'] ?? null) ? $field->block($row['type']) : null;

                if ($block !== null && is_array($row['content'] ?? null)) {
                    $row['content'] = $this->handle($block->fields(), $row['content'], $locale);
                }

                return $row;
            }),
            default => $value,
        };
    }

    /**
     * A translatable value given alone (a text, a list, a rich text document) goes to the locale.
     */
    protected function inLocale(Field $field, mixed $value, ?string $locale): mixed
    {
        if ($locale === null || $value === null || ! $field->isTranslatable()) {
            return $value;
        }

        $isPerLocale = is_array($value) && ! ($field instanceof RichText && array_key_exists('type', $value))
            && ($value === [] || ! array_is_list($value));

        return $isPerLocale ? $value : [$locale => $value];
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
