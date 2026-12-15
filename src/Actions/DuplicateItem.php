<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Slug;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;

/**
 * Creates a copy of an item, as currently edited (its pending draft included), through the
 * module form like a new item: the copy is unpublished, its title says "(copy)" in each of its
 * languages ("(copie)" in French), its slugs are made again from that title and its blocks get new ids.
 */
class DuplicateItem
{
    public function __construct(
        protected GetFormData $getFormData,
        protected SaveModuleContent $saveModuleContent,
    ) {}

    public function handle(Module $module, Model $item): Model
    {
        $values = $this->getFormData->handle($module, $item);

        if ($module->hasRevisions()) {
            $values = [...$values, ...($item->draftRevision()->first()->payload ?? [])];
        }

        foreach ($module->fields() as $name => $field) {
            if ($field instanceof Slug) {
                $values[$name] = null;
            }

            if ($field instanceof Blocks && is_array($values[$name] ?? null)) {
                $values[$name] = array_map(fn (array $block): array => [...$block, 'id' => null], $values[$name]);
            }
        }

        $titleField = $module->titleField();

        if (isset($values[$titleField])) {
            $values[$titleField] = is_array($values[$titleField])
                ? collect($values[$titleField])->map(fn (mixed $title, string $locale): mixed => filled($title) ? $title.$this->copySuffix($locale) : $title)->all()
                : $values[$titleField].$this->copySuffix(app(AdminPhp::class)->interfaceLocale());
        }

        return $this->saveModuleContent->handle($module, $values);
    }

    /**
     * The words added to a copied title, in the language of that title.
     */
    protected function copySuffix(string $locale): string
    {
        return __('adminphp::form.copy_suffix', [], $locale);
    }
}
