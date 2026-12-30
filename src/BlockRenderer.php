<?php

namespace AdminPhp;

use AdminPhp\Blocks\Block as BlockDefinition;
use AdminPhp\Fields\Blocks;
use AdminPhp\Models\Block;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;

/**
 * Renders the blocks of a content on the site: each block with its own Blade view,
 * resources/views/blocks/{type}.blade.php by default, which receives $block and $item, plus
 * what the viewData() method of the block class adds. The blocks of AdminPHP come with a view of
 * their own, used until the application writes one.
 */
class BlockRenderer
{
    /**
     * @param  Collection<int, Block>  $blocks  In their order.
     * @param  array<string, string>  $views  Views by block type, replacing the default ones.
     */
    public function render(Collection $blocks, Model $item, array $views = []): HtmlString
    {
        $html = '';
        $definitions = $this->blockDefinitions($item);

        foreach ($blocks as $block) {
            $definition = $definitions[$block->type] ?? null;
            $view = $views[$block->type] ?? $this->viewName($block->type);

            if (! isset($views[$block->type]) && ! View::exists($view)) {
                $view = $definition?->view() ?? $view;
            }

            $html .= $this->renderBlock($block, $item, $view, $definition);
        }

        return new HtmlString($html);
    }

    /**
     * The default view of a block type: the adminphp.blocks.views folder, then the type.
     */
    public function viewName(string $type): string
    {
        return trim((string) config('adminphp.blocks.views', 'blocks'), '.').'.'.$type;
    }

    /**
     * The block classes the item may hold, by type: those allowed in the Blocks fields of the
     * modules managing its model.
     *
     * @return array<string, BlockDefinition>
     */
    protected function blockDefinitions(Model $item): array
    {
        $definitions = [];

        foreach (app(AdminPhp::class)->modules() as $module) {
            if (! $item instanceof ($module->modelClass())) {
                continue;
            }

            foreach ($module->fields() as $field) {
                if ($field instanceof Blocks) {
                    $definitions += $field->blocks();
                }
            }
        }

        return $definitions;
    }

    protected function renderBlock(Block $block, Model $item, string $view, ?BlockDefinition $definition): string
    {
        if (View::exists($view)) {
            return View::make($view, [
                ...($definition?->viewData($block, $item) ?? []),
                'block' => $block,
                'item' => $item,
            ])->render();
        }

        // A block whose view is not written yet: say which file to create while developing,
        // and leave it out of a site in production rather than break the whole page.
        if (! config('app.debug')) {
            return '';
        }

        return sprintf(
            '<div style="border:1px dashed #e5342b;border-radius:6px;padding:12px 16px;color:#e5342b;font:14px/1.5 system-ui,sans-serif">%s</div>',
            e(app(AdminPhp::class)->trans('messages.blocks.missing_view', ['type' => $block->type, 'path' => str_replace('.', '/', $view)])),
        );
    }
}
