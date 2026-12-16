<?php

namespace AdminPhp\Actions;

use AdminPhp\AdminPhp;
use AdminPhp\Modules\Module;
use Illuminate\Database\Eloquent\Model;

/**
 * An item as edited in the admin: its pending draft when there is one, else its live
 * values, with its publication state when the module is publishable.
 */
class GetItemData
{
    public function __construct(
        protected AdminPhp $adminPhp,
        protected GetFormData $getFormData,
    ) {}

    /**
     * @return array{id: mixed, title: string, values: array<string, mixed>, publication: array<string, mixed>|null}
     */
    public function handle(Module $module, Model $item): array
    {
        $values = $this->getFormData->handle($module, $item);
        $publication = null;

        if ($module->isPublishable()) {
            $draft = $module->hasRevisions() ? $item->draftRevision()->with('user:id,name')->first() : null;

            $values = [...$values, ...($draft->payload ?? [])];

            $publication = [
                'status' => $item->status->value,
                'visibility' => $item->visibility()->value,
                'publishedAt' => $item->published_at?->toIso8601String(),
                'publishStartAt' => $item->publish_start_at?->toIso8601String(),
                'publishEndAt' => $item->publish_end_at?->toIso8601String(),
                'hasDraft' => $draft !== null,
                'draftUpdatedAt' => $draft?->updated_at->toIso8601String(),
                'draftUpdatedBy' => $draft?->user?->name,
            ];
        }

        return [
            'id' => $item->getKey(),
            'title' => $module->itemTitle($item, $this->adminPhp->defaultLocale()),
            'values' => $values,
            'publication' => $publication,
        ];
    }
}
