<?php

namespace AdminPhp\Console;

use AdminPhp\AdminPhp;
use AdminPhp\Console\Concerns\DeclaresModuleRoutes;
use AdminPhp\Console\Concerns\GeneratesFromStubs;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;

#[AsCommand(name: 'adminphp:make:module')]
class MakeModuleCommand extends Command
{
    use DeclaresModuleRoutes;
    use GeneratesFromStubs;

    protected $signature = 'adminphp:make:module
        {name : Name of the model, e.g. Project}
        {--publishable : Contents with their own page on the site: publication, slug and preview}
        {--revisions : Changes of a published item wait in a draft, and published versions are kept (implies --publishable)}
        {--translatable : Contents are translated in the locales of the admin}
        {--trashable : Deleted items go to a trash first}
        {--sortable : Items are ordered by hand}
        {--nested : Items can be nested under others (implies --sortable)}
        {--blocks : The content is made of blocks}
        {--factory : Create the factory of the model, for tests and seeders}
        {--force : Overwrite the model, the module and the factory if they exist}';

    protected $description = 'Create a module of the admin with its model and migration, declared in routes/adminphp.php';

    /**
     * Features of a module generated without options: a content with its own page on the site.
     *
     * @var array<int, string>
     */
    protected const BASE_FEATURES = ['publishable'];

    /**
     * Features asked when none is given as an option, in an interactive terminal
     * (described in lang/{locale}/console.php).
     *
     * @var array<int, string>
     */
    protected const FEATURES = ['publishable', 'revisions', 'translatable', 'trashable', 'sortable', 'nested', 'blocks'];

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(AdminPhp $adminPhp): int
    {
        $model = Str::studly(Str::replaceEnd('Module', '', (string) $this->argument('name')));

        if ($model === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $model)) {
            $this->components->error('The name must be a class name, e.g. Project.');

            return self::FAILURE;
        }

        $modelPath = app_path("Models/{$model}.php");
        $modulePath = app_path("AdminPhp/Modules/{$model}Module.php");
        $factoryPath = $this->option('factory') ? database_path("factories/{$model}Factory.php") : null;

        if (! $this->option('force')) {
            foreach (array_filter([$modelPath, $modulePath, $factoryPath]) as $path) {
                if ($this->files->exists($path)) {
                    $this->components->error(sprintf('[%s] already exists: use --force to overwrite it.', $this->relativePath($path)));

                    return self::FAILURE;
                }
            }
        }

        $features = $this->features($adminPhp);
        $isTranslatable = in_array('translatable', $features, true);
        $table = Str::snake(Str::pluralStudly($model));
        $appNamespace = $this->appNamespace();

        $this->write($modelPath, $this->model($appNamespace, $model, $features, $isTranslatable));
        $this->writeMigration($table, $this->migration($table, $features, $isTranslatable));
        $this->write($modulePath, $this->module($appNamespace, $model, $features, $isTranslatable));

        if ($factoryPath !== null) {
            $this->write($factoryPath, $this->factory($appNamespace, $model, $features, $isTranslatable));
        }

        $this->declareModuleRoute("{$appNamespace}AdminPhp\\Modules\\{$model}Module");

        $this->components->info("Module [{$model}Module] created.");
        $this->components->bulletList([
            'Add your fields to the migration and to the form of the module, then run: php artisan migrate',
            ...(in_array('blocks', $features, true) ? ['The Blocks field offers a text, an image and a quote: add yours with allow([...Blocks::DEFAULTS, GalleryBlock::class]) (php artisan adminphp:make:block)'] : []),
            ...(in_array('publishable', $features, true) ? ['Show the items on the site with the published() scope, and set $previewView to preview them'] : []),
        ]);

        return self::SUCCESS;
    }

    /**
     * The features given as options, else the base one, else those chosen one by one.
     *
     * @return array<int, string>
     */
    protected function features(AdminPhp $adminPhp): array
    {
        $features = array_values(array_filter(self::FEATURES, fn (string $feature): bool => (bool) $this->option($feature)));

        if ($features === []) {
            $features = $this->input->isInteractive() ? $this->askFeatures($adminPhp) : self::BASE_FEATURES;
        }

        $implied = ['revisions' => 'publishable', 'nested' => 'sortable'];

        foreach ($implied as $feature => $impliedFeature) {
            if (in_array($feature, $features, true) && ! in_array($impliedFeature, $features, true)) {
                $features[] = $impliedFeature;
            }
        }

        return $features;
    }

    /**
     * Offers the base module first; the features are only asked when it is declined.
     * Translations are offered when the admin has several locales.
     *
     * @return array<int, string>
     */
    protected function askFeatures(AdminPhp $adminPhp): array
    {
        if (confirm(label: $adminPhp->trans('console.make_module.base_question'), default: true, hint: $adminPhp->trans('console.make_module.base_hint'))) {
            return self::BASE_FEATURES;
        }

        $features = count($adminPhp->locales()) > 1 ? self::FEATURES : array_diff(self::FEATURES, ['translatable']);
        $options = array_combine($features, array_map(fn (string $feature): string => $adminPhp->trans("console.make_module.features.{$feature}"), $features));

        return array_values(multiselect(
            label: $adminPhp->trans('console.make_module.features_question'),
            options: $options,
            default: self::BASE_FEATURES,
            hint: $adminPhp->trans('console.make_module.features_hint'),
        ));
    }

    protected function write(string $path, string $contents): void
    {
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $contents);
        $this->components->twoColumnDetail($this->relativePath($path), '<fg=green;options=bold>CREATED</>');
    }

    /**
     * Writes the migration unless one already creates the table: it may have run already.
     */
    protected function writeMigration(string $table, string $contents): void
    {
        $name = "create_{$table}_table.php";
        $directory = database_path('migrations');

        if ($this->files->glob("{$directory}/*_{$name}") !== []) {
            $this->components->twoColumnDetail("Migration [{$name}]", '<fg=yellow;options=bold>ALREADY EXISTS</>');

            return;
        }

        $this->write("{$directory}/".Carbon::now()->format('Y_m_d_His')."_{$name}", $contents);
    }

    /**
     * @param  array<int, string>  $features
     */
    protected function model(string $appNamespace, string $model, array $features, bool $isTranslatable): string
    {
        $traits = [
            'blocks' => 'AdminPhp\Concerns\HasBlocks',
            'nested' => 'AdminPhp\Concerns\HasNesting',
            'revisions' => 'AdminPhp\Concerns\HasRevisions',
            'sortable' => 'AdminPhp\Concerns\HasPosition',
            'publishable' => 'AdminPhp\Concerns\HasPublication',
            'translatable' => 'Spatie\Translatable\HasTranslations',
            'factory' => 'Illuminate\Database\Eloquent\Factories\HasFactory',
            'ulids' => 'Illuminate\Database\Eloquent\Concerns\HasUlids',
            'trashable' => 'Illuminate\Database\Eloquent\SoftDeletes',
        ];

        $hasFactory = (bool) $this->option('factory');
        $enabled = [...$features, 'ulids', ...($hasFactory ? ['factory'] : [])];
        $traits = array_intersect_key($traits, array_flip($enabled));
        $imports = [
            ...array_values($traits),
            'Illuminate\Database\Eloquent\Model',
            ...($hasFactory ? ["Database\\Factories\\{$model}Factory"] : []),
        ];
        sort($imports);

        $traitNames = array_map('class_basename', array_values($traits));
        sort($traitNames);

        $body = $isTranslatable ? "\n    /**\n     * @var array<int, string>\n     */\n    public array \$translatable = ['title'];\n" : '';

        return $this->fromStub('model', [
            'namespace' => "{$appNamespace}Models",
            'imports' => implode("\n", array_map(fn (string $import): string => "use {$import};", $imports)),
            'class' => $model,
            'factory' => $hasFactory ? "    /** @use HasFactory<{$model}Factory> */\n" : '',
            'traits' => implode(', ', $traitNames),
            'body' => $body,
        ]);
    }

    /**
     * @param  array<int, string>  $features
     */
    protected function factory(string $appNamespace, string $model, array $features, bool $isTranslatable): string
    {
        $hasSlug = in_array('publishable', $features, true);
        $title = "rtrim(fake()->unique()->sentence(4), '.')";

        $imports = array_filter([
            'AdminPhp\Factories\BuildsContent',
            "{$appNamespace}Models\\{$model}",
            'Illuminate\Database\Eloquent\Factories\Factory',
            $hasSlug && $isTranslatable ? 'Illuminate\Support\Arr' : null,
            $hasSlug ? 'Illuminate\Support\Str' : null,
        ]);
        sort($imports);

        $attributes = array_filter([
            "'title' => ".($isTranslatable ? "['".app(AdminPhp::class)->defaultLocale()."' => {$title}]" : $title).',',
            $hasSlug ? "'slug' => fn (array \$attributes) => Str::slug(".($isTranslatable ? "Arr::first(Arr::wrap(\$attributes['title']))" : "\$attributes['title']").'),' : null,
        ]);

        return $this->fromStub('factory', [
            'imports' => implode("\n", array_map(fn (string $import): string => "use {$import};", $imports)),
            'class' => "{$model}Factory",
            'model' => $model,
            'attributes' => implode("\n", array_map(fn (string $attribute): string => "            {$attribute}", $attributes)),
        ]);
    }

    /**
     * @param  array<int, string>  $features
     */
    protected function migration(string $table, array $features, bool $isTranslatable): string
    {
        $has = fn (string $feature): bool => in_array($feature, $features, true);

        $columns = array_filter([
            "\$table->ulid('id')->primary();",
            $isTranslatable ? "\$table->jsonb('title');" : "\$table->string('title');",
            $has('publishable') ? "\$table->string('slug')->unique();" : null,
            $has('publishable') ? '$table->publication();' : null,
            $has('sortable') ? '$table->position();' : null,
            $has('nested') ? '$table->nesting();' : null,
            '$table->timestamps();',
            $has('trashable') ? '$table->softDeletes();' : null,
        ]);

        return $this->fromStub('migration', [
            'table' => $table,
            'columns' => implode("\n", array_map(fn (string $column): string => "            {$column}", $columns)),
        ]);
    }

    /**
     * @param  array<int, string>  $features
     */
    protected function module(string $appNamespace, string $model, array $features, bool $isTranslatable): string
    {
        $has = fn (string $feature): bool => in_array($feature, $features, true);

        $imports = array_filter([
            "{$appNamespace}Models\\{$model}",
            $has('blocks') ? 'AdminPhp\Fields\Blocks' : null,
            $has('publishable') ? 'AdminPhp\Fields\Slug' : null,
            'AdminPhp\Fields\Text',
            'AdminPhp\Modules\Module',
        ]);
        sort($imports);

        $label = fn (string $key): string => var_export(app(AdminPhp::class)->trans("console.labels.{$key}"), true);

        $fields = array_filter([
            "Text::make('title')->label({$label('title')})".($isTranslatable ? '->translatable()' : '').'->required(),',
            $has('publishable') ? "Slug::make('slug')->label({$label('slug')})->from('title')->prefix('/".Str::kebab(Str::pluralStudly($model))."/'),"
                : null,
            $has('blocks') ? "Blocks::make('content')->label({$label('content')}),"
                : null,
        ]);

        return $this->fromStub('module', [
            'namespace' => "{$appNamespace}AdminPhp\\Modules",
            'imports' => implode("\n", array_map(fn (string $import): string => "use {$import};", $imports)),
            'class' => "{$model}Module",
            'model' => $model,
            'properties' => $has('nested') ? "\n    protected int \$nestingDepth = 1;\n" : '',
            'fields' => implode("\n", array_map(fn (string $field): string => "            {$field}", $fields)),
        ]);
    }
}
