<?php

namespace AdminPhp\Http\Controllers;

use AdminPhp\Actions\BuildPreview;
use AdminPhp\Actions\DuplicateItem;
use AdminPhp\Actions\ListModuleItems;
use AdminPhp\Actions\ManageEditLock;
use AdminPhp\Actions\PublishItem;
use AdminPhp\Actions\ReorderItems;
use AdminPhp\Actions\RestoreRevision;
use AdminPhp\Actions\RunBulkAction;
use AdminPhp\Actions\SaveDraft;
use AdminPhp\Actions\SaveModuleContent;
use AdminPhp\Actions\SyncMediaUsages;
use AdminPhp\Actions\UnpublishItem;
use AdminPhp\AdminPhp;
use AdminPhp\Enums\RevisionStatus;
use AdminPhp\Http\Controllers\Concerns\ResolvesModuleItems;
use AdminPhp\Models\Lock;
use AdminPhp\Models\Revision;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use Throwable;

/**
 * Admin API of the items of a module: listing, editing, publication, revisions, trash and locks.
 *
 * Each module declared in routes/adminphp.php has its own routes, all served by this controller:
 * what a module does is described by its Module class. `$this->module()` is the module of the request.
 */
class ModuleController
{
    use ResolvesModuleItems;

    public function __construct(protected AdminPhp $adminPhp) {}

    /**
     * Items of a module for the admin listing. Query: `search`, `filters[name]=value`,
     * `view` (all, published, unpublished, pending), `sort` (a column, "-" for descending) and `page`.
     */
    public function index(Request $request, ListModuleItems $listModuleItems): JsonResponse
    {
        $filters = $request->query('filters');
        $sort = $request->query('sort');

        return response()->json($listModuleItems->handle($this->module(), [
            'search' => (string) $request->query('search', ''),
            'filters' => is_array($filters) ? $filters : [],
            'view' => (string) $request->query('view', 'all'),
            'sort' => is_string($sort) && $sort !== '' ? $sort : null,
            'page' => (int) $request->query('page', 1),
        ]));
    }

    public function show(string $id): JsonResponse
    {
        $moduleDefinition = $this->module();

        return $this->itemResponse($moduleDefinition, $this->findItem($moduleDefinition, $id));
    }

    public function store(Request $request, SaveModuleContent $saveModuleContent): JsonResponse
    {
        $moduleDefinition = $this->module();

        abort_if($moduleDefinition->isSingleton() && $moduleDefinition->singletonItem() !== null, 409, $this->adminPhp->trans('messages.items.singleton_exists'));

        $item = $saveModuleContent->handle($moduleDefinition, $request->all());

        return $this->itemResponse($moduleDefinition, $item, 201);
    }

    /**
     * Saves the changes: in place, or into the draft of a published item.
     */
    public function update(Request $request, SaveDraft $saveDraft, string $id): JsonResponse
    {
        $moduleDefinition = $this->module();

        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $item = $saveDraft->handle($moduleDefinition, $item, $request->all());

        return $this->itemResponse($moduleDefinition, $item);
    }

    /**
     * Moves the item to the trash, from where it can be restored.
     */
    public function destroy(string $id): Response
    {
        $moduleDefinition = $this->module();

        abort_unless($moduleDefinition->isTrashable(), 404);

        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $item->delete();

        return response()->noContent();
    }

    public function duplicate(DuplicateItem $duplicateItem, string $id): JsonResponse
    {
        $moduleDefinition = $this->module();

        abort_if($moduleDefinition->isSingleton(), 404);

        $copy = $duplicateItem->handle($moduleDefinition, $this->findItem($moduleDefinition, $id));

        return $this->itemResponse($moduleDefinition, $copy, 201);
    }

    /**
     * Applies a listing action (publish, unpublish, trash, restore, delete) to the selected items.
     */
    public function bulk(Request $request, RunBulkAction $runBulkAction): JsonResponse
    {
        $moduleDefinition = $this->module();

        abort_if($moduleDefinition->isSingleton(), 404);

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(RunBulkAction::ACTIONS)],
            'ids' => ['required', 'array', 'list', 'max:100'],
            'ids.*' => ['string'],
        ]);

        try {
            $result = $runBulkAction->handle($moduleDefinition, $validated['action'], $validated['ids']);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return response()->json(['data' => $result]);
    }

    /**
     * Saves the order chosen by drag and drop in the listing of a sortable module.
     */
    public function reorder(Request $request, ReorderItems $reorderItems): Response
    {
        $moduleDefinition = $this->module();

        abort_unless($moduleDefinition->isSortable(), 404);

        $reorderItems->handle($moduleDefinition, (array) $request->input('items', []));

        return response()->noContent();
    }

    /**
     * Renders the site's view of an item with the values of the admin form, nothing saved.
     * Body: `values` (the form) and `locale` (the language to preview). Without `id`, previews a new item.
     */
    public function preview(Request $request, BuildPreview $buildPreview, ?string $id = null): JsonResponse
    {
        $moduleDefinition = $this->module();

        abort_unless($moduleDefinition->isPreviewable(), 404);

        $validated = $request->validate([
            'values' => ['nullable', 'array'],
            'locale' => ['nullable', 'string', Rule::in($this->adminPhp->locales())],
        ]);

        $item = $id === null ? null : $this->findItem($moduleDefinition, $id);

        // The site renders in the previewed language, the admin's default one unless another is asked.
        App::setLocale($validated['locale'] ?? $this->adminPhp->defaultLocale());

        try {
            $preview = $moduleDefinition->preview($buildPreview->handle($moduleDefinition, $validated['values'] ?? [], $item));
            $html = $preview instanceof Renderable ? $preview->render() : $preview;
        } catch (Throwable $exception) {
            report($exception);

            // A failing view wraps the original error with the view's file path, which editors do not need.
            while ($exception instanceof ViewException && $exception->getPrevious() !== null) {
                $exception = $exception->getPrevious();
            }

            return response()->json(['message' => $this->adminPhp->trans('messages.items.preview_failed', ['error' => $exception->getMessage()])], 422);
        }

        return response()->json(['data' => ['html' => $html]]);
    }

    /**
     * Takes or renews the edit lock of the item; with `takeOver`, takes it from someone else.
     * The editor calls it when it opens and every 30 seconds while it stays open.
     */
    public function lock(Request $request, ManageEditLock $manageEditLock, string $id): JsonResponse
    {
        $moduleDefinition = $this->module();

        $lock = $manageEditLock->acquire($this->findItem($moduleDefinition, $id), $this->adminPhp->user(), $request->boolean('takeOver'));

        return response()->json(['data' => $this->lockData($lock)]);
    }

    /**
     * Releases the lock when the editor closes.
     */
    public function unlock(ManageEditLock $manageEditLock, string $id): Response
    {
        $moduleDefinition = $this->module();

        $manageEditLock->release($this->findItem($moduleDefinition, $id), $this->adminPhp->user());

        return response()->noContent();
    }

    /**
     * Publishes the item with its draft, the unsaved `values` and the publication window.
     */
    public function publish(Request $request, PublishItem $publishItem, string $id): JsonResponse
    {
        $moduleDefinition = $this->publishableModule();
        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $validated = $request->validate([
            'values' => ['nullable', 'array'],
            'publishStartAt' => ['nullable', 'date'],
            'publishEndAt' => ['nullable', 'date', $request->filled('publishStartAt') ? 'after:publishStartAt' : 'after:now'],
        ]);

        $publishItem->handle(
            $moduleDefinition,
            $item,
            $validated['values'] ?? [],
            $request->date('publishStartAt'),
            $request->date('publishEndAt'),
        );

        return $this->itemResponse($moduleDefinition, $item);
    }

    public function unpublish(UnpublishItem $unpublishItem, string $id): JsonResponse
    {
        $moduleDefinition = $this->publishableModule();

        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $item = $unpublishItem->handle($moduleDefinition, $item);

        return $this->itemResponse($moduleDefinition, $item);
    }

    /**
     * Drops the pending changes: the item goes back to its published values.
     */
    public function discardDraft(SyncMediaUsages $syncMediaUsages, string $id): JsonResponse
    {
        $moduleDefinition = $this->moduleWithRevisions();
        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $item->draftRevision()->delete();
        $syncMediaUsages->forItem($moduleDefinition, $item);

        return $this->itemResponse($moduleDefinition, $item);
    }

    /**
     * Published versions of the item, most recent first.
     */
    public function revisions(string $id): JsonResponse
    {
        $moduleDefinition = $this->moduleWithRevisions();
        $item = $this->findItem($moduleDefinition, $id);

        $revisions = $item->revisions()
            ->where('status', RevisionStatus::Published)
            ->with('user:id,name')
            ->limit(50)
            ->get(['id', 'status', 'user_id', 'created_at']);

        return response()->json([
            'data' => $revisions->map(fn (Revision $revision): array => [
                'id' => $revision->id,
                'createdAt' => $revision->created_at->toIso8601String(),
                'userName' => $revision->user?->name,
            ])->all(),
        ]);
    }

    public function restoreRevision(RestoreRevision $restoreRevision, string $id, string $revision): JsonResponse
    {
        $moduleDefinition = $this->moduleWithRevisions();
        $item = $this->findItem($moduleDefinition, $id);
        $this->ensureNotLockedByOther($item);

        $revisionToRestore = $item->revisions()
            ->where('status', RevisionStatus::Published)
            ->findOrFail($revision);

        $restoreRevision->handle($moduleDefinition, $item, $revisionToRestore);

        return $this->itemResponse($moduleDefinition, $item);
    }

    /**
     * @return array{isMine: bool, userName: string|null, lockedAt: string}
     */
    protected function lockData(Lock $lock): array
    {
        return [
            'isMine' => $lock->user_id === $this->adminPhp->user()?->getKey(),
            'userName' => $lock->user?->name,
            'lockedAt' => $lock->locked_at->toIso8601String(),
        ];
    }
}
