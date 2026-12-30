<?php

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use AdminPhp\Tests\Console\InstallCommandTestCase;
use AdminPhp\Tests\Routing\ModuleRoutesTestCase;
use AdminPhp\Tests\TestCase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(InstallCommandTestCase::class)->in('Console');
uses(ModuleRoutesTestCase::class, RefreshDatabase::class)->in('Routing');

/**
 * Logs a new admin user in for the current test.
 */
function actingAsAdmin(): User
{
    $user = User::factory()->create();

    test()->actingAs($user, app(AdminPhp::class)->guardName());

    return $user;
}

/**
 * Creates an article through the admin API and returns its id.
 *
 * @param  array<string, mixed>  $values
 */
function createArticleItem(array $values = []): string
{
    return test()->postJson('/admin/api/modules/article/items', [
        'title' => ['fr' => 'Version 1'],
        ...$values,
    ])->assertCreated()->json('data.id');
}

/**
 * @param  array<string, mixed>  $payload
 */
function publishArticleItem(string $id, array $payload = []): void
{
    test()->postJson("/admin/api/modules/article/items/{$id}/publish", $payload)->assertOk();
}

/**
 * Makes the fake "public" disk refuse to write the files whose path ends with the given text, every
 * file by default, as an S3 bucket with the wrong keys does. Without `$throws`, the default of
 * Laravel, the disk only answers false.
 */
function refuseWrites(bool $throws = false, string $suffix = ''): void
{
    $root = Storage::disk('public')->path('');

    $adapter = new class($root, $suffix) extends LocalFilesystemAdapter
    {
        public function __construct(string $root, private string $refusedSuffix)
        {
            parent::__construct($root);
        }

        public function write(string $path, string $contents, Config $config): void
        {
            $this->refuse($path);
            parent::write($path, $contents, $config);
        }

        public function writeStream(string $path, $contents, Config $config): void
        {
            $this->refuse($path);
            parent::writeStream($path, $contents, $config);
        }

        private function refuse(string $path): void
        {
            if (str_ends_with($path, $this->refusedSuffix)) {
                throw UnableToWriteFile::atLocation($path, 'Access denied');
            }
        }
    };

    Storage::set('public', new FilesystemAdapter(new Filesystem($adapter), $adapter, ['throw' => $throws, 'url' => '/storage']));
}
