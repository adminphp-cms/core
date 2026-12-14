<?php

namespace AdminPhp\Forms;

use AdminPhp\Fields\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;

/**
 * Validation of a form declared as a list of fields, shared by modules and settings.
 */
trait HasFields
{
    /**
     * @return array<int, Field>
     */
    abstract public function form(): array;

    /**
     * Validates a submitted form and returns the values of the declared fields only.
     *
     * @param  array<string, mixed>  $input
     * @param  bool  $onlyPresentFields  Validate only the fields present in the input (partial update).
     * @param  Model|null  $item  The edited item, null when creating one (or for the settings).
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, bool $onlyPresentFields = false, ?Model $item = null): array
    {
        $validator = Validator::make(
            $input,
            $this->validationRules($input, $onlyPresentFields, $item),
            $this->validationMessages($input),
            $this->validationAttributes($input),
        );

        // Checks of several fields together, once each field is valid on its own.
        $validator->after(function (LaravelValidator $validator) use ($item): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->validateTogether($validator->getData(), $item) as $path => $message) {
                $validator->errors()->add($path, $message);
            }
        });

        $validated = $validator->validate();

        // A hidden field keeps its stored value: showing it again gives it back.
        return array_intersect_key($validated, $this->visibleFields($input, $item));
    }

    /**
     * The fields shown with the given input. The field a visibility depends on is read from the
     * input, or from what is saved when the input leaves it out (the autosave of a draft).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, Field>
     */
    public function visibleFields(array $input, ?Model $item = null): array
    {
        $fields = $this->fields();

        return array_filter($fields, function (Field $field) use ($fields, $input, $item): bool {
            $dependency = $field->visibilityField();

            if ($dependency === null) {
                return true;
            }

            $value = match (true) {
                array_key_exists($dependency, $input) => $input[$dependency],
                isset($fields[$dependency]) => $this->storedValue($fields[$dependency], $item),
                default => null,
            };

            return $field->isVisibleWith($value);
        });
    }

    /**
     * The saved value of a field, as the form edits it: the one of the edited item, if any.
     */
    protected function storedValue(Field $field, ?Model $item): mixed
    {
        return $item !== null ? $field->valueFromModel($item) : null;
    }

    /**
     * Checks of several fields together, such as an end after a start. Gives the errors by field
     * name (or input path), each shown under its field: `['end_on' => 'La fin doit suivre le début.']`.
     * Runs once every field is valid on its own; `$values` are the submitted ones (only the changed
     * fields for an autosave of a draft), `$item` is null when creating.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function validateTogether(array $values, ?Model $item): array
    {
        return [];
    }

    /**
     * @return array<string, Field>
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->form() as $field) {
            $fields[$field->name] = $field;
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  bool  $onlyPresentFields  Validate only the fields present in the input (partial update).
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(array $input, bool $onlyPresentFields = false, ?Model $item = null): array
    {
        $rules = [];

        foreach ($this->visibleFields($input, $item) as $name => $field) {
            if ($onlyPresentFields && ! array_key_exists($name, $input)) {
                continue;
            }

            $rules = [...$rules, ...$field->validationRules($name, $input[$name] ?? null, $item)];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function validationMessages(array $input): array
    {
        $messages = [];

        foreach ($this->fields() as $name => $field) {
            $messages = [...$messages, ...$field->validationMessages($name, $input[$name] ?? null)];
        }

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function validationAttributes(array $input): array
    {
        $attributes = [];

        foreach ($this->fields() as $name => $field) {
            $attributes = [...$attributes, ...$field->validationAttributes($name, $input[$name] ?? null)];
        }

        return $attributes;
    }
}
