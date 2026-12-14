<?php

namespace AdminPhp\Settings;

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Field;
use AdminPhp\Fields\Slug;
use AdminPhp\Forms\HasFields;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Site-wide values edited in the admin ("Settings"), such as the homepage or the
 * contact email. Declared like a module form, stored as key/value pairs, read on
 * the site with `app(AdminPhp::class)->setting('homepage')`.
 */
abstract class Settings
{
    use HasFields;

    /**
     * Title of the settings page in the admin, "Settings" when left empty.
     */
    protected string $title = '';

    /**
     * Short sentence shown under the title.
     */
    protected string $description = '';

    /**
     * Fields that only make sense on a model (they store rows or derive values on save).
     *
     * @var array<int, class-string<Field>>
     */
    protected const UNSUPPORTED_FIELDS = [Blocks::class, Slug::class];

    /**
     * @return array<int, Field>
     */
    abstract public function form(): array;

    /**
     * The saved value of a setting, as the form edits it.
     */
    protected function storedValue(Field $field, ?Model $item): mixed
    {
        return app(SettingsStore::class)->formValues($this)[$field->name] ?? null;
    }

    public function title(): string
    {
        return $this->title !== '' ? $this->title : app(AdminPhp::class)->trans('messages.defaults.settings_title');
    }

    public function description(): string
    {
        return $this->description;
    }

    /**
     * @throws LogicException When a field type cannot be stored as a setting.
     */
    public function ensureSupportedFields(): void
    {
        foreach ($this->fields() as $field) {
            foreach (self::UNSUPPORTED_FIELDS as $unsupported) {
                if ($field instanceof $unsupported) {
                    throw new LogicException(sprintf('Setting [%s] cannot be a %s field.', $field->name, class_basename($unsupported)));
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toSchema(): array
    {
        return [
            'title' => $this->title(),
            'description' => $this->description(),
            'fields' => array_values(array_map(fn (Field $field): array => $field->toSchema(), $this->fields())),
        ];
    }
}
