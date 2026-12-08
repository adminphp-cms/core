<?php

namespace AdminPhp\Fields;

use AdminPhp\Fields\Concerns\IsNotTranslatable;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * A choice among options, given as `value => label`, as a backed enum (labels come
 * from a `label()` method on the enum when it has one) or as a closure returning
 * `value => label`, resolved only when the options are needed (e.g. records to pick from).
 * A multiple select stores a list: cast its column to `array` on the model.
 */
class Select extends Field
{
    use IsNotTranslatable;

    /**
     * @var array<string|int, string>|(Closure(): array<string|int, string>)
     */
    protected array|Closure $options = [];

    protected bool $isMultiple = false;

    public function type(): string
    {
        return 'select';
    }

    /**
     * @param  array<string|int, string>|class-string<BackedEnum>|(Closure(): array<string|int, string>)  $options
     */
    public function options(array|string|Closure $options): static
    {
        if (is_string($options)) {
            if (! is_subclass_of($options, BackedEnum::class)) {
                throw new InvalidArgumentException("Select options must be an array or a backed enum class, [{$options}] given.");
            }

            $options = collect($options::cases())->mapWithKeys(fn (BackedEnum $case): array => [
                $case->value => method_exists($case, 'label') ? $case->label() : Str::headline($case->name),
            ])->all();
        }

        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string|int, string>
     */
    public function resolvedOptions(): array
    {
        if ($this->options instanceof Closure) {
            $this->options = ($this->options)();
        }

        return $this->options;
    }

    public function multiple(bool $isMultiple = true): static
    {
        $this->isMultiple = $isMultiple;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->isMultiple;
    }

    public function validationRules(string $path, mixed $value, ?Model $item = null): array
    {
        $optionRule = Rule::in(array_map(strval(...), array_keys($this->resolvedOptions())));

        if (! $this->isMultiple) {
            return [$path => [$this->isRequired ? 'required' : 'nullable', $optionRule, ...$this->customRules($item)]];
        }

        return [
            $path => [$this->isRequired ? 'required' : 'nullable', 'array', 'list', ...$this->customRules($item)],
            "{$path}.*" => ['distinct', $optionRule],
        ];
    }

    /**
     * Gives back the option keys with their declared type (form inputs send strings).
     */
    public function dehydrate(mixed $value): mixed
    {
        if ($this->isMultiple) {
            return array_values(array_map($this->optionKey(...), is_array($value) ? $value : []));
        }

        return $value === null || $value === '' ? null : $this->optionKey($value);
    }

    public function valueFromModel(Model $model): mixed
    {
        $value = $model->getAttribute($this->name);

        if ($this->isMultiple) {
            return array_map($this->scalarValue(...), is_array($value) ? $value : []);
        }

        return $this->scalarValue($value);
    }

    /**
     * The labels of the chosen options.
     */
    public function listingValue(Model $model, string $locale): ?string
    {
        $options = $this->resolvedOptions();
        $values = $this->valueFromModel($model);
        $labels = [];

        foreach ($this->isMultiple ? $values : [$values] as $value) {
            if ($value !== null && $value !== '') {
                $labels[] = $options[$this->optionKey($value)] ?? (string) $value;
            }
        }

        return $labels === [] ? null : implode(', ', $labels);
    }

    protected function schemaAttributes(): array
    {
        return [
            'multiple' => $this->isMultiple,
            'options' => collect($this->resolvedOptions())
                ->map(fn (string $label, string|int $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    protected function optionKey(mixed $value): string|int
    {
        foreach (array_keys($this->resolvedOptions()) as $key) {
            if ((string) $key === (string) $value) {
                return $key;
            }
        }

        return $value;
    }

    protected function scalarValue(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
