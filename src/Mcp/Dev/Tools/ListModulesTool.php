<?php

namespace AdminPhp\Mcp\Dev\Tools;

use AdminPhp\AdminPhp;
use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Field;
use AdminPhp\Modules\Module;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Spatie\Translatable\HasTranslations;

#[IsReadOnly]
#[Description('Lists the modules declared in routes/adminphp.php with their class, model, table, files, features and fields, the blocks of app/AdminPhp/Blocks and the settings class. A module made by make-module shows up once this server restarts.')]
class ListModulesTool extends Tool
{
    protected string $name = 'list-modules';

    public function handle(Request $request, AdminPhp $adminPhp): Response
    {
        $settings = $adminPhp->settingsForm();

        return Response::json([
            'locales' => $adminPhp->locales(),
            'modules' => array_values(array_map(fn (Module $module): array => $this->module($module), $adminPhp->modules())),
            'blocks' => $this->blockFiles(),
            'settings' => $settings === null ? null : [
                'class' => $settings::class,
                'file' => $this->file($settings::class),
                'fields' => $this->fields($settings->fields()),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function module(Module $module): array
    {
        $modelClass = $module->modelClass();
        $model = new $modelClass;

        return [
            'name' => $module->name(),
            'title' => $module->title(),
            'class' => $module::class,
            'file' => $this->file($module::class),
            'model' => $modelClass,
            'modelFile' => $this->file($modelClass),
            'table' => $model->getTable(),
            'features' => array_keys(array_filter([
                'publishable' => $module->isPublishable(),
                'revisions' => $module->hasRevisions(),
                'translatable' => in_array(HasTranslations::class, class_uses_recursive($model), true),
                'trashable' => $module->isTrashable(),
                'sortable' => $module->isSortable(),
                'nested' => $module->nestingDepth() > 0,
                'singleton' => $module->isSingleton(),
                'blocks' => array_filter($module->fields(), fn (Field $field): bool => $field instanceof Blocks) !== [],
            ])),
            'fields' => $this->fields($module->fields()),
        ];
    }

    /**
     * @param  array<string, Field>  $fields
     * @return array<int, string>
     */
    protected function fields(array $fields): array
    {
        return array_values(array_map(
            fn (Field $field): string => $field->name.': '.$field->type().($field->isTranslatable() ? ', translatable' : '').($field->isRequired() ? ', required' : ''),
            $fields,
        ));
    }

    /**
     * @return array<int, string>
     */
    protected function blockFiles(): array
    {
        $directory = app_path('AdminPhp/Blocks');

        if (! File::isDirectory($directory)) {
            return [];
        }

        return array_map(fn ($file): string => $this->relativePath($file->getPathname()), File::files($directory));
    }

    /**
     * @param  class-string  $class
     */
    protected function file(string $class): ?string
    {
        $path = (new ReflectionClass($class))->getFileName();

        return $path === false ? null : $this->relativePath($path);
    }

    protected function relativePath(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), DIRECTORY_SEPARATOR);
    }
}
