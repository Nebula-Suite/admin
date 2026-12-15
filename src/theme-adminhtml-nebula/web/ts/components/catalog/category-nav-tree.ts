import { inertText } from '../../util/inert-html';
/**
 * `nebulaCategoryNavTree` Alpine component — sidebar tree for the category
 * edit screen. Handles expand/collapse, navigation guarding, and opt-in
 * drag-to-reorder via Sortable.js (same-parent only, buffered until Save).
 *
 * This is the only copy. The phtml used to register a second, hand-maintained
 * one inline — 450 lines of the same component, existing purely so the strings
 * could go through PHP `__()` — which then overrode this bundle at runtime.
 * Two implementations kept in step by hand, and the compiled one was dead code
 * on the one page that used it. The strings now arrive as `config.labels`,
 * translated server-side, so the template contributes translations and this
 * file contributes behaviour.
 *
 * The fallbacks below are what an untranslated install shows; they are not a
 * second source of truth, because the template always sends the full map.
 */

interface TreeNode {
    id: string | number;
    name?: string;
    is_active?: boolean;
    children?: TreeNode[];
}

/** Translated strings, supplied by the template. See DEFAULT_LABELS. */
type CategoryNavTreeLabels = Partial<Record<keyof typeof DEFAULT_LABELS, string>>;

interface CategoryNavTreeConfig {
    tree?: TreeNode[];
    expandedIds?: Record<string, boolean>;
    currentId?: string;
    reorderUrl?: string;
    moveUrl?: string;
    deleteBaseUrl?: string;
    formKey?: string;
    labels?: CategoryNavTreeLabels;
}

const DEFAULT_LABELS = {
    reorderInProgress: 'Save or cancel the reorder first.',
    discardTitle: 'Discard unsaved changes?',
    discardMessage: 'You have edits that will be lost if you leave this page.',
    discardConfirm: 'Discard',
    discardCancel: 'Stay',
    moveTitle: 'Move categories?',
    moveMessage: 'These categories will be moved to a new parent and their storefront URLs will change:',
    moveConfirm: 'Move',
    moveCancel: 'Cancel',
    moveFailed: 'Could not move category.',
    orderSaved: 'Category order saved.',
    orderPartiallyFailed: 'Some categories could not be saved.',
    illegalMove: 'A category cannot be moved into the root level or into one of its own subcategories.',
} as const;

interface ContainerOrderMap {
    [parentId: string]: string[];
}

/* ------------------------------------------------------------------ *
 * Unsaved-changes detection for the category form.
 *
 * This lived in an inline <script> in category_navigation_tree.phtml and was
 * reached from here through `window.Nebula.hasUnsavedCategoryChanges`, typed
 * optional — so when the global was absent, hasUnsavedChanges() returned false
 * and the "Discard unsaved changes?" guard silently did nothing. It is
 * module-local now, so the compiler can see the call.
 *
 * Moving it also showed it had never worked (OPEN-WAVES D27). It compared
 * `new FormData(form)` against a baseline, and on the category form only 10 of
 * 34 controls carry a `name`: every EAV attribute field — Name, Is Active,
 * Include in Navigation Menu, Description, Display Mode — renders as
 * `id="nebula-eav-<code>"` with no name, because the form engine collects those
 * values at submit rather than posting them as named controls. FormData skips a
 * nameless control, so the serialization was 204 bytes of form key and sort-by
 * flags that do not move when you type.
 *
 * WHY THIS IS NOT A VALUE DIFF. Reading the `nebulaModels` store instead was
 * tried first and is wrong for a different reason: a snapshot taken at
 * `alpine:initialized` is not the record the server sent. Fields keep settling
 * after that — the WYSIWYG normalises its HTML on the way into the editor
 * (D21: a Delta cannot round-trip arbitrary HTML), and models registered by
 * later components widen the key set. Measured on category 20: the guard then
 * reported "unsaved changes" on a page nobody had touched, which trains an
 * admin to click through the dialog and is worse than not having it.
 *
 * So the signal is the interaction, not the value. A form is dirty when a
 * *user* has typed in it: `isTrusted` separates a keystroke from Alpine or
 * Quill writing a value back. This over-reports in one case — typing something
 * and undoing it by hand still counts — and that is the safe direction for a
 * guard whose other failure mode is discarding work.
 * ------------------------------------------------------------------ */

const CATEGORY_FORM_SELECTOR = 'form[x-ref="nebulaEavForm"], form[x-ref="nebulaForm"]';

function categoryForm(): HTMLFormElement | null {
    return document.querySelector<HTMLFormElement>(CATEGORY_FORM_SELECTOR);
}

let categoryDirty = false;

/**
 * Only a real user event counts. Alpine painting a model into a control sets
 * `.value` and fires nothing; Quill normalising its HTML writes to the model,
 * not to a form control. Anything synthetic that does reach here — a component
 * dispatching `input` to make x-model notice — is the machine, not the admin.
 */
function markCategoryDirty(event: Event): void {
    if (!event.isTrusted) return;
    categoryDirty = true;
}

function clearCategoryDirty(): void {
    categoryDirty = false;
}

function hasUnsavedCategoryChanges(): boolean {
    return categoryDirty;
}

/*
 * Listeners go on the form in the capture phase, so a field that stops
 * propagation for its own reasons cannot hide an edit.
 *
 * Attached as early as the DOM allows rather than on `alpine:initialized`: the
 * controls exist server-rendered, and the gap between them being typeable and
 * Alpine finishing its walk is time an edit could be missed in.
 */
let dirtyHooked = false;

function watchCategoryForm(): void {
    const form = categoryForm();
    if (!form || form.dataset.nebulaDirtyWatched === '1') return;
    form.dataset.nebulaDirtyWatched = '1';
    form.addEventListener('input', markCategoryDirty, true);
    form.addEventListener('change', markCategoryDirty, true);
    // A save is the record catching up with the screen, so the form is clean
    // again — this matters for Save & Continue, which stays on the page.
    form.addEventListener('submit', clearCategoryDirty, true);
}

function hookCategoryDirtyTracking(): void {
    if (dirtyHooked) return;
    dirtyHooked = true;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchCategoryForm);
    } else {
        watchCategoryForm();
    }
}

/* Test seam: the guard is the part of this component that has been wrong twice,
   and it is not reachable through the Alpine data object. */
export const __categoryState = {
    watch: watchCategoryForm,
    isDirty: hasUnsavedCategoryChanges,
    reset(): void {
        categoryDirty = false;
        dirtyHooked = false;
    },
};

export function registerCategoryNavTree(): void {
    // Hooked at registration, not in the component's init(): registration runs
    // when the bundle loads, which is before Alpine starts, so the
    // `alpine:initialized` listener is always in place before it fires.
    hookCategoryDirtyTracking();

    const install = (): void => {
        window.Alpine?.data('nebulaCategoryNavTree', (config: CategoryNavTreeConfig = {}) => ({
            expanded: { ...(config.expandedIds ?? {}) },
            tree: config.tree ?? [],
            currentId: config.currentId ?? '',
            reorderUrl: config.reorderUrl ?? '',
            moveUrl: config.moveUrl ?? '',
            deleteBaseUrl: config.deleteBaseUrl ?? '',
            formKey: config.formKey ?? '',
            labels: { ...DEFAULT_LABELS, ...(config.labels ?? {}) },
            _sortableInstances: [] as unknown[],
            _sortSaving: false,
            sortMode: false,
            sortDirty: false,
            _savedContainerOrder: null as ContainerOrderMap | null,
            _pendingMoves: [] as { id: string; pid: string; aid: string }[],
            _deleteOpen: false,
            _deleteTarget: null as { id: string; name: string } | null,
            _deleteItems: [] as { id: string | number; name: string; depth: number; isActive: boolean }[],

            init(): void {
                // Sortable is not activated on load — user must click Reorder.
                // Publish the unsaved-reorder state so the drawer refuses to close mid-edit, and
                // warn on a full page unload.
                window.Nebula = window.Nebula ?? {};
                this.$watch('sortDirty', (value: boolean) => {
                    if (window.Nebula) window.Nebula.categoryReorderDirty = !!value;
                });
                window.addEventListener('beforeunload', (event: BeforeUnloadEvent) => {
                    if (this.sortDirty) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
            },

            toggleExpand(id: string | number): void {
                const key = String(id);
                this.expanded[key] = !this.expanded[key];
            },

            expandAll(): void {
                const walk = (nodes: TreeNode[]): void => {
                    for (const n of nodes) {
                        if (n.children && n.children.length) {
                            this.expanded[String(n.id)] = true;
                            walk(n.children);
                        }
                    }
                };
                walk(this.tree);
            },

            collapseAll(): void {
                this.expanded = {};
            },

            // --- Sort mode ---------------------------------------------------

            enableSortMode(): void {
                this._savedContainerOrder = this._captureContainerOrder();
                this.sortMode = true;
                this.$nextTick(() => this._initAllSortables());
            },

            disableSortMode(): void {
                this._destroyAllSortables();
                this.sortMode = false;
                this.sortDirty = false;
                this._savedContainerOrder = null;
                this._pendingMoves = [];
            },

            cancelSort(): void {
                window.location.reload();
            },

            async saveSort(): Promise<void> {
                // Re-parenting changes a category's storefront URL, so confirm it explicitly
                // (plain same-parent reordering saves without a prompt).
                if (this._pendingMoves.length > 0) {
                    const summary = this._pendingMoves
                        .map((move) => {
                            const moved = this._findNodeInTree(move.id);
                            const target = this._findNodeInTree(move.pid);
                            return `${moved?.name ?? move.id} → ${target?.name ?? move.pid}`;
                        })
                        .join(', ');

                    const confirmed = await window.Nebula?.confirm?.({
                        title: this.labels.moveTitle,
                        message: this.labels.moveMessage + ' ' + summary,
                        danger: true,
                        confirmText: this.labels.moveConfirm,
                        cancelText: this.labels.moveCancel,
                    });
                    if (!confirmed) return;
                }

                this._applySort();
            },

            _applySort(): void {
                this._sortSaving = true;
                this._savePendingChanges().then((success) => {
                    this._sortSaving = false;
                    if (success) {
                        this.disableSortMode();
                    }
                });
            },

            _captureContainerOrder(): ContainerOrderMap {
                const state: ContainerOrderMap = {};
                document.querySelectorAll<HTMLElement>('[data-sort-container]').forEach((el) => {
                    const parentId = el.dataset['parentId'] ?? '';
                    state[parentId] = Array.from(
                        el.querySelectorAll<HTMLElement>(':scope > [data-cat-id]')
                    ).map((child) => child.dataset['catId'] ?? '');
                });
                return state;
            },

            _savePendingChanges(): Promise<boolean> {
                // Step 1: replay cross-parent moves sequentially
                const moveChain = this._pendingMoves.reduce(
                    (chain: Promise<boolean>, move: { id: string; pid: string; aid: string }) =>
                        chain.then((ok) => (ok ? this._moveCategoryAsync(move.id, move.pid, move.aid) : false)),
                    Promise.resolve(true)
                );

                return moveChain.then((movesOk) => {
                    if (!movesOk) {
                        window.nebulaToast?.('error', this.labels.moveFailed);
                        window.location.reload();
                        return false;
                    }

                    // Step 2: reorder changed same-parent containers in parallel
                    const current = this._captureContainerOrder();
                    const original = this._savedContainerOrder ?? {};
                    const saves: Promise<boolean>[] = [];

                    document.querySelectorAll<HTMLElement>('[data-sort-container]').forEach((el) => {
                        const parentId = el.dataset['parentId'] ?? '';
                        const currentIds = current[parentId] ?? [];
                        const originalIds = original[parentId] ?? [];
                        if (JSON.stringify(currentIds) !== JSON.stringify(originalIds)) {
                            saves.push(this._reorderSiblingsAsync(parentId, currentIds));
                        }
                    });

                    if (saves.length === 0) {
                        window.nebulaToast?.('success', this.labels.orderSaved);
                        return true;
                    }

                    return Promise.all(saves).then((results) => {
                        const allOk = results.every(Boolean);
                        if (allOk) {
                            window.nebulaToast?.('success', 'Category order saved.');
                        } else {
                            window.nebulaToast?.('error', this.labels.orderPartiallyFailed);
                        }
                        return allOk;
                    });
                });
            },

            _moveCategoryAsync(id: string, pid: string, aid: string): Promise<boolean> {
                const body = new URLSearchParams({ id, pid, aid, form_key: this.formKey as string });
                return fetch(this.moveUrl as string, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: body.toString(),
                })
                    .then((r) => r.json() as Promise<{ error: boolean; messages?: string }>)
                    .then((data) => {
                        if (data.error && data.messages) {
                            const text = inertText(data.messages);
                            if (text) window.nebulaToast?.('error', text);
                        }
                        return !data.error;
                    })
                    .catch(() => false);
            },

            _reorderSiblingsAsync(parentId: string, ids: string[]): Promise<boolean> {
                const url = (this.reorderUrl as string) + '?form_key=' + encodeURIComponent(this.formKey as string);
                return fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ parent_id: parentId, ids }),
                })
                    .then((r) => r.json() as Promise<{ success: boolean }>)
                    .then((data) => !!data.success)
                    .catch(() => false);
            },

            // --- Navigation guard --------------------------------------------

            async confirmCategorySwitch(url: string): Promise<void> {
                if (this.sortMode && this.sortDirty) {
                    window.nebulaToast?.('error', this.labels.reorderInProgress);
                    return;
                }

                if (this.sortMode && !this.sortDirty) {
                    this.disableSortMode();
                }

                if (!this.hasUnsavedChanges()) {
                    this.closeCategoryDrawer();
                    window.location.href = url;
                    return;
                }

                const confirmed = await window.Nebula?.confirm?.({
                    title: this.labels.discardTitle,
                    message: this.labels.discardMessage,
                    danger: true,
                    confirmText: this.labels.discardConfirm,
                    cancelText: this.labels.discardCancel,
                });
                if (confirmed) {
                    this.closeCategoryDrawer();
                    window.location.href = url;
                }
            },

            hasUnsavedChanges(): boolean {
                return hasUnsavedCategoryChanges();
            },

            closeCategoryDrawer(): void {
                const drawerRoot = document.querySelector<HTMLElement>('[data-nebula-category-drawer]');
                if (!drawerRoot || !window.Alpine || typeof Alpine.$data !== 'function') return;
                try {
                    const drawerData = Alpine.$data(
                        drawerRoot as Parameters<typeof Alpine.$data>[0],
                    ) as { closeDrawer?: () => void };
                    drawerData?.closeDrawer?.();
                } catch {
                    // Ignore drawer close failures
                }
            },

            // --- Drag-to-reorder (same-parent only) --------------------------

            _initAllSortables(): void {
                this._destroyAllSortables();
                document.querySelectorAll<HTMLElement>('[data-sort-container]').forEach((el) => {
                    if (!window.Sortable) return;
                    // Drag reorders within a parent and (deliberately) allows re-parenting across
                    // containers. `put` refuses any drop into the root-level container so a category
                    // can never be dragged up to become a root category — that is the corruption we
                    // guard against. Re-parenting into a real category is confirmed on Save, and
                    // Nebula\Grid\Plugin\Catalog\GuardCategoryMove is the hard server backstop.
                    const instance = window.Sortable.create(el, {
                        group: {
                            name: 'cat-tree',
                            pull: true,
                            put: (to: { el: HTMLElement }) =>
                                parseInt(to.el.dataset['parentId'] ?? '0', 10) > 1,
                        },
                        handle: '[data-cat-drag-handle]',
                        draggable: '[data-cat-id]',
                        animation: 150,
                        ghostClass: 'opacity-40',
                        onEnd: (evt) => this._onSortEnd(evt as unknown as SortableEvent),
                    });
                    (this._sortableInstances as unknown[]).push(instance);
                });
            },

            _destroyAllSortables(): void {
                for (const s of this._sortableInstances as { destroy?: () => void }[]) {
                    s?.destroy?.();
                }
                this._sortableInstances = [];
            },

            _onSortEnd(evt: SortableEvent): void {
                if (!evt.item || !evt.from || !evt.to) return;
                const movedId = (evt.item as HTMLElement).dataset['catId'];
                if (!movedId) return;

                const fromParentId = (evt.from as HTMLElement).dataset['parentId'];
                const toParentId = (evt.to as HTMLElement).dataset['parentId'] ?? '';

                if (fromParentId !== toParentId) {
                    // Re-parent. Refuse the absolute root and the item's own subtree, then buffer the
                    // move — it is summarised and confirmed in saveSort() before anything persists,
                    // and rejected server-side if it still targets the root.
                    if (
                        parseInt(toParentId || '0', 10) <= 1 ||
                        movedId === toParentId ||
                        this._isAncestorOf(movedId, toParentId)
                    ) {
                        (evt.from as HTMLElement).insertBefore(
                            evt.item as HTMLElement,
                            (evt.from as HTMLElement).children[evt.oldIndex ?? 0] ?? null
                        );
                        window.nebulaToast?.('error', this.labels.illegalMove);
                        return;
                    }
                    const siblings = Array.from(
                        (evt.to as HTMLElement).querySelectorAll<HTMLElement>(':scope > [data-cat-id]')
                    );
                    const newIdx = siblings.indexOf(evt.item as HTMLElement);
                    const aid = newIdx > 0 ? (siblings[newIdx - 1]!.dataset['catId'] ?? '0') : '0';
                    this._pendingMoves.push({ id: movedId, pid: toParentId, aid });
                }

                this.sortDirty = true;
                // Same-parent reorders are derived from the DOM in _savePendingChanges() on Save.
            },

            _findNodeInTree(id: string | number, nodes?: TreeNode[]): TreeNode | null {
                const list = nodes ?? this.tree;
                for (const node of list) {
                    if (String(node.id) === String(id)) return node;
                    if (node.children?.length) {
                        const found = this._findNodeInTree(id, node.children);
                        if (found) return found;
                    }
                }
                return null;
            },

            _countDescendants(id: string | number): number {
                const node = this._findNodeInTree(id);
                if (!node) return 0;
                const count = (n: TreeNode): number => {
                    let total = 0;
                    for (const child of n.children ?? []) {
                        total += 1 + count(child);
                    }
                    return total;
                };
                return count(node);
            },

            _isAncestorOf(ancestorId: string | number, descendantId: string | number): boolean {
                const ancestor = this._findNodeInTree(ancestorId);
                if (!ancestor) return false;
                const has = (n: TreeNode, targetId: string): boolean => {
                    for (const child of n.children ?? []) {
                        if (String(child.id) === targetId) return true;
                        if (has(child, targetId)) return true;
                    }
                    return false;
                };
                return has(ancestor, String(descendantId));
            },

            confirmDeleteCategory(id: string, name: string): void {
                const items: { id: string | number; name: string; depth: number; isActive: boolean }[] = [];
                const flatten = (node: TreeNode, depth: number): void => {
                    items.push({
                        id: node.id,
                        name: node.name ?? '',
                        depth,
                        isActive: node.is_active !== false,
                    });
                    for (const child of node.children ?? []) {
                        flatten(child, depth + 1);
                    }
                };
                const node = this._findNodeInTree(id);
                if (node) flatten(node, 0);
                this._deleteTarget = { id, name };
                this._deleteItems = items;
                this._deleteOpen = true;
            },

            _cancelDelete(): void {
                this._deleteOpen = false;
                this._deleteTarget = null;
                this._deleteItems = [];
            },

            _executeDelete(): void {
                if (this._deleteTarget) {
                    window.location.href = (this.deleteBaseUrl as string) + 'id/' + this._deleteTarget.id + '/';
                }
            },
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}

interface SortableEvent {
    item?: Node | HTMLElement | null;
    from?: Element | null;
    to?: Element | null;
    oldIndex?: number;
    newIndex?: number;
}
