<?php

namespace AdminPhp\Factories;

use AdminPhp\Actions\PrepareContentInput;
use AdminPhp\Actions\SyncBlocks;
use AdminPhp\Actions\SyncRelated;
use AdminPhp\AdminPhp;
use AdminPhp\Enums\PublicationStatus;
use AdminPhp\Fields\Blocks;
use AdminPhp\Fields\Browser;
use AdminPhp\Modules\Module;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * States of the factory of a model managed by a module: its publication, the contents chosen in
 * its Browser fields and its blocks. The form is not validated, so a test can make an incomplete
 * content; AdminPhp\Content makes one the way the admin does.
 *
 * @mixin Factory<Model>
 */
trait BuildsContent
{
    /**
     * Online, since now unless a publication date is given.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PublicationStatus::Published,
            'published_at' => $attributes['published_at'] ?? now(),
        ]);
    }

    /**
     * Offline, never published.
     */
    public function unpublished(): static
    {
        return $this->state([
            'status' => PublicationStatus::Draft,
            'published_at' => null,
        ]);
    }

    /**
     * Published, but shown on the site from the given date only (in a week by default).
     */
    public function scheduled(?DateTimeInterface $startAt = null): static
    {
        return $this->published()->state(['publish_start_at' => $startAt ?? now()->addWeek()]);
    }

    /**
     * Chooses contents in a Browser field, in that order. A factory makes them for each content.
     *
     * @param  Model|Factory<covariant Model>|iterable<int, Model>  $contents
     */
    public function withRelated(string $field, Model|Factory|iterable $contents): static
    {
        $browser = $this->contentModule()->fields()[$field] ?? null;

        if (! $browser instanceof Browser) {
            throw new InvalidArgumentException(sprintf('Module [%s] has no Browser field [%s].', $this->contentModule()->name(), $field));
        }

        return $this->afterCreating(function (Model $model) use ($browser, $contents): void {
            $contents = $contents instanceof Factory ? $contents->create() : $contents;

            app(SyncRelated::class)->handle($model, $browser, $browser->references($contents));
        });
    }

    /**
     * Fills a Blocks field, the first one of the module by default, with blocks written as the
     * form sends them: [['type' => 'text', 'content' => ['body' => '## Markdown']]]. A translatable
     * value given without its locale goes to the default one.
     *
     * @param  array<int, array{type: string, content?: array<string, mixed>}>  $blocks
     */
    public function withBlocks(array $blocks, ?string $field = null): static
    {
        $module = $this->contentModule();
        $zone = $field === null
            ? collect($module->fields())->first(fn (mixed $candidate): bool => $candidate instanceof Blocks)
            : ($module->fields()[$field] ?? null);

        if (! $zone instanceof Blocks) {
            throw new InvalidArgumentException(sprintf('Module [%s] has no Blocks field%s.', $module->name(), $field === null ? '' : " [{$field}]"));
        }

        foreach ($blocks as $block) {
            if ($zone->block($block['type']) === null) {
                throw new InvalidArgumentException(sprintf(
                    'The field [%s] of the module [%s] does not offer the block [%s]. Available: %s.',
                    $zone->name,
                    $module->name(),
                    $block['type'],
                    implode(', ', array_keys($zone->blocks())),
                ));
            }
        }

        return $this->afterCreating(function (Model $model) use ($zone, $blocks): void {
            $values = app(PrepareContentInput::class)->handle([$zone->name => $zone], [$zone->name => $blocks], app(AdminPhp::class)->defaultLocale());

            app(SyncBlocks::class)->handle($model, $zone, $values[$zone->name]);
        });
    }

    /**
     * The module of the admin managing the model of the factory.
     */
    protected function contentModule(): Module
    {
        foreach (app(AdminPhp::class)->modules() as $module) {
            if ($module->modelClass() === $this->modelName()) {
                return $module;
            }
        }

        throw new LogicException(sprintf('No module of the admin manages the model [%s]: declare it in routes/adminphp.php.', $this->modelName()));
    }
}
