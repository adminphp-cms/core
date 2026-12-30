<?php

namespace AdminPhp\Console;

use AdminPhp\AdminPhp;
use AdminPhp\BlockRenderer;
use AdminPhp\Console\Concerns\GeneratesFromStubs;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'adminphp:make:block')]
class MakeBlockCommand extends Command
{
    use GeneratesFromStubs;

    protected $signature = 'adminphp:make:block
        {name : Name of the block, e.g. Gallery}
        {--force : Overwrite the block and its view if they exist}';

    protected $description = 'Create a block for the Blocks fields of the admin, with its view on the site';

    public function handle(Filesystem $files, AdminPhp $adminPhp, BlockRenderer $renderer): int
    {
        $name = Str::studly(Str::replaceEnd('Block', '', (string) $this->argument('name')));

        if ($name === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $this->components->error('The name must be a class name, e.g. Gallery.');

            return self::FAILURE;
        }

        $class = "{$name}Block";
        $path = app_path("AdminPhp/Blocks/{$class}.php");
        $relativePath = $this->relativePath($path);

        if ($files->exists($path) && ! $this->option('force')) {
            $this->components->error("[{$relativePath}] already exists: use --force to overwrite it.");

            return self::FAILURE;
        }

        $replacements = [
            'namespace' => $this->appNamespace().'AdminPhp\Blocks',
            'class' => $class,
            'title' => Str::headline($name),
            'translatable' => count($adminPhp->locales()) > 1 ? '->translatable()' : '',
            'text_label' => var_export($adminPhp->trans('console.labels.text'), true),
        ];

        $type = Str::kebab($name);
        $viewPath = $this->viewPath($renderer->viewName($type));
        $keepsView = $files->exists($viewPath) && ! $this->option('force');

        $this->write($files, $path, $this->fromStub('block', $replacements));

        if ($keepsView) {
            $this->components->twoColumnDetail($this->relativePath($viewPath), '<fg=yellow;options=bold>ALREADY EXISTS</>');
            $this->components->warn("The view [{$this->relativePath($viewPath)}] already exists and was kept: use --force to overwrite it.");
        } else {
            $this->write($files, $viewPath, $this->fromStub('block-view', []));
        }

        $this->components->info("Block [{$class}] created, stored with the type \"{$type}\".");
        $this->components->bulletList([
            "Allow it in a Blocks field: Blocks::make('content')->allow([...Blocks::DEFAULTS, {$class}::class])",
        ]);

        return self::SUCCESS;
    }

    protected function write(Filesystem $files, string $path, string $contents): void
    {
        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $contents);
        $this->components->twoColumnDetail($this->relativePath($path), '<fg=green;options=bold>CREATED</>');
    }

    /**
     * File of a view of the site, in the first folder of views as the generators of Laravel do.
     */
    protected function viewPath(string $view): string
    {
        $directory = config('view.paths')[0] ?? resource_path('views');

        return $directory.'/'.str_replace('.', '/', $view).'.blade.php';
    }
}
