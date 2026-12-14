<?php

namespace AdminPhp\Fields;

use AdminPhp\AdminPhp;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Translatable\HasTranslations;

abstract class Field
{
    protected ?string $label = null;

    protected bool $isTranslatable = false;

    protected bool $isRequired = false;

    protected ?string $note = null;

    protected ?string $placeholder = null;

    protected mixed $default = null;

    protected bool $isInSidebar = false;

    /**
     * @var array<int, mixed>
     */
    protected array $rules = [];

    /**
     * Rules that depend on the edited item, given by rules(fn (?Model $item) => [...]).
     *
     * @var (Closure(?Model): array<int, mixed>)|null
     */
    protected ?Closure $rulesUsing = null;

    /**
     * Messages of the rules of this field, by rule name.
     *
     * @var array<string, string>
     */
    protected array $messages = [];

    /**
     * When the field shows, given by another field of the same form, block or repeater row:
     * its value is one of `values` (in), or it is filled or empty.
     *
     * @var array{field: string, operator: 'in'|'filled'|'empty', values: array<int, mixed>}|null
     */
    protected ?array $visibility = null;

    final public function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Identifier of the field type, used by the admin front to pick its component.
     */
    abstract public function type(): string;

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function translatable(bool $isTranslatable = true): static
    {
        $this->isTranslatable = $isTranslatable;

        return $this;
    }

    public function required(bool $isRequired = true): static
    {
        $this->isRequired = $isRequired;

        return $this;
    }

    /**
     * Help shown under the field, e.g. what the value is used for or the expected format.
     */
    public function note(string $note): static
    {
        $this->note = $note;

        return $this;
    }

    /**
     * Shows the field in the side column of the form, beside the publication, instead of in the content.
     */
    public function inSidebar(bool $isInSidebar = true): static
    {
        $this->isInSidebar = $isInSidebar;

        return $this;
    }

    /**
     * Shows the field only while another field of the same form has one of the given values
     * (`visibleWhen('kind', 'external')`, `visibleWhen('kind', ['a', 'b'])`, `visibleWhen('is_event', true)`).
     * A hidden field is not validated, and its value is kept as it is.
     */
    public function visibleWhen(string $field, mixed $values): static
    {
        $this->visibility = ['field' => $field, 'operator' => 'in', 'values' => is_array($values) ? array_values($values) : [$values]];

        return $this;
    }

    /**
     * Shows the field only while another field of the same form has a value.
     */
    public function visibleWhenFilled(string $field): static
    {
        $this->visibility = ['field' => $field, 'operator' => 'filled', 'values' => []];

        return $this;
    }

    /**
     * Shows the field only while another field of the same form is empty.
     */
    public function visibleWhenEmpty(string $field): static
    {
        $this->visibility = ['field' => $field, 'operator' => 'empty', 'values' => []];

        return $this;
    }

    /**
     * The field its visibility depends on, null when it always shows.
     */
    public function visibilityField(): ?string
    {
        return $this->visibility['field'] ?? null;
    }

    /**
     * Whether the field shows, given the value of the field its visibility depends on.
     */
    public function isVisibleWith(mixed $value): bool
    {
        if ($this->visibility === null) {
            return true;
        }

        return match ($this->visibility['operator']) {
            'filled' => self::isFilled($value),
            'empty' => ! self::isFilled($value),
            'in' => self::matchesAny($value, $this->visibility['values']),
        };
    }

    /**
     * Whether the field shows among the given values of its form (or block, or repeater row).
     *
     * @param  array<string, mixed>  $values
     */
    public function isVisibleAmong(array $values): bool
    {
        $field = $this->visibilityField();

        return $field === null || $this->isVisibleWith($values[$field] ?? null);
    }

    /**
     * A value counts as filled when it holds anything but blanks and false: a text, an item of
     * a list, a text in one of the locales of a translated field.
     */
    protected static function isFilled(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, fn (mixed $item): bool => self::isFilled($item)) !== [];
        }

        return $value !== false && ! blank($value);
    }

    /**
     * Whether the value, or one item of a list (a multiple select), is one of the expected ones.
     * Values are compared as text, so "2" from a form matches 2, and true matches "1".
     *
     * @param  array<int, mixed>  $expected
     */
    protected static function matchesAny(mixed $value, array $expected): bool
    {
        // An unset toggle counts as false.
        $normalize = fn (mixed $item): ?string => match (true) {
            $item === null => '0',
            is_bool($item) => $item ? '1' : '0',
            is_scalar($item) => (string) $item,
            default => null,
        };

        $candidates = array_filter(array_map($normalize, is_array($value) && array_is_list($value) ? $value : [$value]), fn (?string $item): bool => $item !== null);
        $expected = array_filter(array_map(fn (mixed $item): ?string => $item === null ? null : $normalize($item), $expected), fn (?string $item): bool => $item !== null);

        return array_intersect($candidates, $expected) !== [];
    }

    public function isInSidebar(): bool
    {
        return $this->isInSidebar;
    }

    /**
     * Example shown in the empty input, instead of the label.
     */
    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Value of the field in a new content (item, block, repeater row, settings never saved).
     * A string given to a translatable field is the value of the default locale.
     */
    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    /**
     * The default value, in the shape the form edits: per locale for a translatable field.
     */
    public function defaultValue(): mixed
    {
        if ($this->isTranslatable && $this->default !== null && ! is_array($this->default)) {
            return [app(AdminPhp::class)->defaultLocale() => $this->default];
        }

        return $this->default;
    }

    /**
     * Rules added to those of the field. Give a closure for rules that depend on the edited item
     * (null when creating one), e.g. `fn (?Model $item) => [Rule::unique('articles')->ignore($item)]`.
     *
     * @param  array<int, mixed>|(Closure(?Model): array<int, mixed>)  $rules
     */
    public function rules(array|Closure $rules): static
    {
        if ($rules instanceof Closure) {
            $this->rulesUsing = $rules;
        } else {
            $this->rules = $rules;
        }

        return $this;
    }

    /**
     * Messages of the rules of this field, by rule name: `['email' => 'Adresse e-mail invalide.']`.
     *
     * @param  array<string, string>  $messages
     */
    public function messages(array $messages): static
    {
        $this->messages = $messages;

        return $this;
    }

    /**
     * The messages of the field for the validator, keyed by input path and rule (every locale
     * of a translatable field, every value of a list).
     *
     * @return array<string, string>
     */
    public function validationMessages(string $path, mixed $value): array
    {
        $paths = [$path, "{$path}.*"];

        if ($this->isTranslatable) {
            foreach (app(AdminPhp::class)->locales() as $locale) {
                $paths[] = "{$path}.{$locale}";
            }
        }

        $messages = [];

        foreach ($paths as $messagePath) {
            foreach ($this->messages as $rule => $message) {
                $messages["{$messagePath}.{$rule}"] = $message;
            }
        }

        return $messages;
    }

    /**
     * The rules given with rules(), the closure ones resolved for the edited item.
     *
     * @return array<int, mixed>
     */
    protected function customRules(?Model $item): array
    {
        return [...$this->rules, ...($this->rulesUsing !== null ? ($this->rulesUsing)($item) : [])];
    }

    public function getLabel(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    public function isTranslatable(): bool
    {
        return $this->isTranslatable;
    }

    public function isRequired(): bool
    {
        return $this->isRequired;
    }

    /**
     * Validation rules for the value located at the given input path.
     * A required translatable field is only required in the default locale.
     *
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(string $path, mixed $value, ?Model $item = null): array
    {
        if (! $this->isTranslatable) {
            return [$path => [$this->isRequired ? 'required' : 'nullable', ...$this->valueRules($item)]];
        }

        $adminPhp = app(AdminPhp::class);

        $rules = [$path => [$this->isRequired ? 'required' : 'nullable', 'array']];

        foreach ($adminPhp->locales() as $locale) {
            $isRequiredInLocale = $this->isRequired && $locale === $adminPhp->defaultLocale();

            $rules["{$path}.{$locale}"] = [$isRequiredInLocale ? 'required' : 'nullable', ...$this->valueRules($item)];
        }

        return $rules;
    }

    /**
     * Human names of the validated paths, so messages read "Titre (EN)" rather than "title.en".
     *
     * @return array<string, string>
     */
    public function validationAttributes(string $path, mixed $value): array
    {
        $attributes = [$path => $this->getLabel()];

        if ($this->isTranslatable) {
            foreach (app(AdminPhp::class)->locales() as $locale) {
                $attributes["{$path}.{$locale}"] = sprintf('%s (%s)', $this->getLabel(), strtoupper($locale));
            }
        }

        return $attributes;
    }

    /**
     * Normalizes a validated input value before it is stored.
     */
    public function dehydrate(mixed $value): mixed
    {
        if (! $this->isTranslatable) {
            return $value;
        }

        $translations = [];

        foreach (app(AdminPhp::class)->locales() as $locale) {
            if (filled($value[$locale] ?? null)) {
                $translations[$locale] = $value[$locale];
            }
        }

        return $translations;
    }

    /**
     * Writes the value on the model before it is saved.
     */
    public function fillModel(Model $model, mixed $value): void
    {
        $value = $this->dehydrate($value);

        if (! $this->isTranslatable) {
            $model->setAttribute($this->name, $value);

            return;
        }

        $this->ensureModelTranslates($model);

        $model->replaceTranslations($this->name, $value);
    }

    /**
     * Writes the value on an unsaved copy of the model shown in a preview. Nothing is
     * stored: fields that save outside the model's columns keep their value in memory.
     */
    public function fillPreview(Model $model, mixed $value): void
    {
        $this->fillModel($model, $value);
    }

    /**
     * Last chance to complete the model before it is saved. Called on every save for every
     * field of the form, even when the field was not submitted (partial update, new item),
     * once the submitted values are filled in.
     */
    public function beforeModelSave(Model $model): void {}

    /**
     * Persists what lives outside the model's own columns, once the model is saved.
     */
    public function afterModelSaved(Model $model, mixed $value): void {}

    /**
     * Reads the form value back from the model.
     */
    public function valueFromModel(Model $model): mixed
    {
        if (! $this->isTranslatable) {
            return $model->getAttribute($this->name);
        }

        $this->ensureModelTranslates($model);

        return $model->getTranslations($this->name);
    }

    /**
     * Ids of the medias of the library the value uses, so an image is not deleted while
     * a content shows it. Fields holding other fields (blocks, repeaters) collect theirs.
     *
     * @return array<int, string>
     */
    public function mediaIds(mixed $value): array
    {
        return [];
    }

    /**
     * How the value is shown in a listing column: text, boolean, date, datetime or image.
     * Null when the field cannot be shown as a column (rich text, blocks, lists…).
     */
    public function listingType(): ?string
    {
        return 'text';
    }

    /**
     * The value shown in a listing column, in the given locale (with a fallback on the others).
     */
    public function listingValue(Model $model, string $locale): mixed
    {
        $value = app(AdminPhp::class)->translate($this->valueFromModel($model), $locale);

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Description of the field sent to the admin front.
     *
     * @return array<string, mixed>
     */
    public function toSchema(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type(),
            'label' => $this->getLabel(),
            'translatable' => $this->isTranslatable,
            'required' => $this->isRequired,
            'note' => $this->note,
            'placeholder' => $this->placeholder,
            'default' => $this->defaultValue(),
            'sidebar' => $this->isInSidebar,
            'visibleWhen' => $this->visibility,
            ...$this->schemaAttributes(),
        ];
    }

    /**
     * Type-specific attributes added to the schema.
     *
     * @return array<string, mixed>
     */
    protected function schemaAttributes(): array
    {
        return [];
    }

    /**
     * Rules applied to a single value (one locale for translatable fields).
     *
     * @return array<int, mixed>
     */
    protected function valueRules(?Model $item = null): array
    {
        return $this->customRules($item);
    }

    protected function ensureModelTranslates(Model $model): void
    {
        if (! in_array(HasTranslations::class, class_uses_recursive($model), true)
            || ! $model->isTranslatableAttribute($this->name)) {
            throw new LogicException(sprintf(
                'Field [%s] is translatable: add [%s] to the $translatable attributes of [%s] (HasTranslations).',
                $this->name,
                $this->name,
                $model::class,
            ));
        }
    }
}
