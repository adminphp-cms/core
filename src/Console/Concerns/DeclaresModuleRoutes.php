<?php

namespace AdminPhp\Console\Concerns;

/**
 * Writes the application's routes/adminphp.php, where the modules of the admin are declared.
 * Needs the GeneratesFromStubs concern and a `$files` filesystem.
 */
trait DeclaresModuleRoutes
{
    protected function routesFilePath(): string
    {
        return (string) config('adminphp.routes');
    }

    /**
     * Creates the routes file from its stub, unless the application already has one.
     */
    protected function ensureRoutesFile(): void
    {
        $path = $this->routesFilePath();

        if ($this->files->exists($path)) {
            return;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $this->fromStub('routes', []));
        $this->components->twoColumnDetail($this->relativePath($path), '<fg=green;options=bold>CREATED</>');
    }

    /**
     * Adds `AdminPhpRoutes::module(Module::class);` to the routes file, with its imports.
     */
    protected function declareModuleRoute(string $moduleClass): void
    {
        $this->ensureRoutesFile();

        $path = $this->routesFilePath();
        $contents = $this->files->get($path);
        $declaration = sprintf('AdminPhpRoutes::module(%s::class);', class_basename($moduleClass));

        if ($this->isModuleDeclared($contents, class_basename($moduleClass))) {
            $this->components->twoColumnDetail("{$this->relativePath($path)} [".class_basename($moduleClass).']', '<fg=yellow;options=bold>ALREADY DECLARED</>');

            return;
        }

        foreach (['AdminPhp\Facades\AdminPhpRoutes', $moduleClass] as $import) {
            $contents = $this->addImport($contents, $import);
        }

        $this->files->put($path, rtrim($contents)."\n\n{$declaration}\n");
        $this->components->twoColumnDetail("{$this->relativePath($path)} [".class_basename($moduleClass).']', '<fg=green;options=bold>DECLARED</>');
    }

    /**
     * Whether a line of code declares the module: an example in a comment does not count.
     */
    protected function isModuleDeclared(string $contents, string $moduleBasename): bool
    {
        $pattern = '/^[ \t]*AdminPhpRoutes::module\(\s*(?:\\\\?[\w\\\\]+\\\\)?'.preg_quote($moduleBasename, '/').'::class/m';

        return preg_match($pattern, $contents) === 1;
    }

    /**
     * Adds a `use` statement after the last one of the file (or after the opening tag), unless it is there.
     */
    protected function addImport(string $contents, string $class): string
    {
        $statement = "use {$class};";

        if (preg_match('/^'.preg_quote($statement, '/').'$/m', $contents) === 1) {
            return $contents;
        }

        if (preg_match_all('/^use [^;]+;$/m', $contents, $matches, PREG_OFFSET_CAPTURE) > 0) {
            [$lastImport, $offset] = end($matches[0]);
            $position = $offset + strlen($lastImport);

            return substr($contents, 0, $position)."\n{$statement}".substr($contents, $position);
        }

        return (string) preg_replace('/^<\?php\s*/', "<?php\n\n{$statement}\n\n", $contents, 1);
    }
}
