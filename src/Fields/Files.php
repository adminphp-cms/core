<?php

namespace AdminPhp\Fields;

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Concerns\IsNotTranslatable;
use AdminPhp\Models\Media;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Files of the media library to download from the site (PDF, documents…), in the order chosen.
 * Stores a list of media ids: cast its column to `array` on the model, and read them on the
 * site with `Media::findInOrder($model->documents)`.
 */
class Files extends Field
{
    use IsNotTranslatable;

    protected ?int $max = null;

    public function type(): string
    {
        return 'files';
    }

    /**
     * How many files can be attached at most.
     */
    public function max(int $max): static
    {
        $this->max = max(1, $max);

        return $this;
    }

    public function validationRules(string $path, mixed $value, ?Model $item = null): array
    {
        return [
            $path => [
                $this->isRequired ? 'required' : 'nullable',
                'array',
                'list',
                ...($this->max !== null ? ["max:{$this->max}"] : []),
                $this->filesExist(...),
                ...$this->customRules($item),
            ],
        ];
    }

    /**
     * Checks the files as a whole, so the error shows under the field.
     *
     * @param  Closure(string): mixed  $fail
     */
    protected function filesExist(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = is_array($value) ? $value : [];

        if (array_filter($ids, fn (mixed $id): bool => ! is_string($id) || ! Str::isUlid($id)) !== []) {
            $fail(app(AdminPhp::class)->trans('messages.media.invalid_file'));

            return;
        }

        if (count(array_unique($ids)) !== count($ids)) {
            $fail(app(AdminPhp::class)->trans('messages.media.duplicate_file'));

            return;
        }

        if (Media::query()->whereKey($ids)->count() !== count($ids)) {
            $fail(app(AdminPhp::class)->trans('messages.media.missing_file'));
        }
    }

    public function dehydrate(mixed $value): mixed
    {
        return is_array($value) ? array_values(array_filter($value, fn (mixed $id): bool => is_string($id) && $id !== '')) : [];
    }

    public function valueFromModel(Model $model): mixed
    {
        $value = parent::valueFromModel($model);

        // Without an `array` cast on the model, the column comes back as JSON.
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values($value) : [];
    }

    public function defaultValue(): mixed
    {
        return parent::defaultValue() ?? [];
    }

    public function mediaIds(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    protected function schemaAttributes(): array
    {
        return ['max' => $this->max];
    }
}
