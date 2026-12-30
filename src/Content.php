<?php

namespace AdminPhp;

use AdminPhp\Actions\PrepareContentInput;
use AdminPhp\Actions\PublishItem;
use AdminPhp\Actions\SaveModuleContent;
use AdminPhp\Modules\Module;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Creates the contents of a module from code, such as the ones a new site starts with, validated
 * and saved as the admin does:
 *
 *     Content::in(PageModule::class)->once('slug')->publish(['title' => 'About', 'slug' => 'about']);
 *
 * The values are the ones of the form, with shortcuts: Markdown for a rich text, models for a
 * Browser field, and a translatable value without its locale goes to the default one.
 */
class Content
{
    protected bool $isOnce = false;

    protected ?string $onceField = null;

    final public function __construct(protected Module $module) {}

    /**
     * @param  class-string<Module>  $moduleClass  A module declared in the admin.
     */
    public static function in(string $moduleClass): static
    {
        return new static(app(AdminPhp::class)->module((new $moduleClass)->name()));
    }

    /**
     * Makes the content only if none has the same value in the given field, trash included. The
     * existing one is returned as it is, so a seeder can run again. A singleton needs no field.
     */
    public function once(?string $field = null): static
    {
        if ($field === null && ! $this->module->isSingleton()) {
            throw new LogicException(sprintf('Name the field that recognises a content of the module [%s], e.g. once(\'slug\').', $this->module->name()));
        }

        if ($field !== null && ! isset($this->module->fields()[$field])) {
            throw new InvalidArgumentException(sprintf('Module [%s] has no field [%s].', $this->module->name(), $field));
        }

        $this->isOnce = true;
        $this->onceField = $field;

        return $this;
    }

    /**
     * Creates the content. In a publishable module it stays offline.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function create(array $values): Model
    {
        $values = $this->prepare($values);

        return $this->existing($values) ?? app(SaveModuleContent::class)->handle($this->module, $values);
    }

    /**
     * Creates the content and publishes it, in the given period if any. Nothing is saved when it
     * cannot be published.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function publish(array $values, ?CarbonInterface $startAt = null, ?CarbonInterface $endAt = null): Model
    {
        $values = $this->prepare($values);
        $existing = $this->existing($values);

        if ($existing !== null) {
            return $existing;
        }

        return (new ($this->module->modelClass()))->getConnection()->transaction(fn (): Model => app(PublishItem::class)->handle(
            $this->module,
            app(SaveModuleContent::class)->handle($this->module, $values),
            publishStartAt: $startAt,
            publishEndAt: $endAt,
        ));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function prepare(array $values): array
    {
        return app(PrepareContentInput::class)->handle($this->module->fields(), $values, app(AdminPhp::class)->defaultLocale());
    }

    /**
     * The content once() finds, null when it has to be made.
     *
     * @param  array<string, mixed>  $values
     */
    protected function existing(array $values): ?Model
    {
        if ($this->module->isSingleton()) {
            $item = $this->module->singletonItem();

            if ($item !== null && ! $this->isOnce) {
                throw new LogicException(sprintf('The module [%s] holds a single content, which exists already: use once() to keep it.', $this->module->name()));
            }

            return $item;
        }

        return $this->onceField === null ? null : $this->itemWithSameValue($this->onceField, $values[$this->onceField] ?? null);
    }

    /**
     * Compares the value as it is stored; a translated one in the first locale filled.
     */
    protected function itemWithSameValue(string $name, mixed $value): ?Model
    {
        $field = $this->module->fields()[$name];
        $value = $field->isTranslatable() && ! is_array($value) ? null : $field->dehydrate($value);
        $column = $name;

        if ($field->isTranslatable() && is_array($value) && $value !== []) {
            $column = "{$name}->".array_key_first($value);
            $value = reset($value);
        }

        if (! is_scalar($value) || $value === '') {
            throw new InvalidArgumentException(sprintf('once(\'%s\') needs a value in this field, a text or a number, to recognise the content.', $name));
        }

        $query = (new ($this->module->modelClass()))->newQuery();

        if (in_array(SoftDeletes::class, class_uses_recursive($this->module->modelClass()), true)) {
            $query->withTrashed();
        }

        return $query->where($column, $value)->first();
    }
}
