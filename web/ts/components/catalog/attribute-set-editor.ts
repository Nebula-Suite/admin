/**
 * `attributeSetEditor` Alpine component — the groups / attributes editor on the
 * product attribute set edit screen.
 *
 * This is the only copy. The template used to register a second one inline —
 * 230 lines of the same component, written that way so its strings could go
 * through PHP `__()` — and the inline copy was the one that ran, because
 * `nebula-catalog-product.js` was never loaded on `catalog_product_set_edit`.
 * So this file was dead code on the one screen it exists for, and the two
 * drifted apart in both directions: the inline copy gained `toggleAllGroups()`
 * and a POST-based set delete, this one still had `window.location.href` for a
 * controller that only answers POST. The layout loads the bundle now and the
 * strings arrive translated in `config.messages`, so the template contributes
 * translations and this file contributes behaviour.
 *
 * The DEFAULT_MESSAGES below are what an untranslated install would show; they
 * are not a second source of truth, because the template always sends the full
 * map.
 */

interface AttributeRow {
    attribute_id: number | string;
    code: string;
    label: string;
    entity_id?: number | string | undefined;
    is_user_defined?: boolean | number | undefined;
    is_unassignable?: boolean | undefined;
    is_configurable?: boolean | undefined;
}

interface GroupRow {
    id: number | string;
    name: string;
    sort_order: number;
    attributes: AttributeRow[];
    collapsed: boolean;
    editing: boolean;
    addingAttribute: boolean;
    attrSearch: string;
}

const DEFAULT_MESSAGES = {
    promptGroup: 'Add attribute group',
    groupNameLabel: 'Group name',
    addGroupAction: 'Add group',
    groupExists: 'A group with this name already exists.',
    systemAttrsTitle: 'This group cannot be deleted',
    systemAttrs: 'This group contains system attributes. Move them to another group first.',
    configurableGroup: 'This group contains attributes used in configurable products. Please move these attributes to another group and try again.',
    configurableAttr: 'This attribute is used in configurable products. You cannot remove it from the attribute set.',
    configurableTitle: 'Attribute in use',
    confirmDeleteGroup: 'Its attributes will be moved to Unassigned.',
    confirmDeleteGroupTitle: 'Delete this group?',
    confirmDeleteGroupAction: 'Delete group',
    confirmDeleteSet: 'All products using this set will be removed. This cannot be undone.',
    confirmDeleteSetTitle: 'Delete this attribute set?',
    confirmDeleteSetAction: 'Delete set',
    saveOk: 'Saved successfully.',
    saveError: 'An error occurred while saving.',
    nameRequired: 'Attribute set name is required.',
} as const;

/** Translated strings, supplied by the template. See DEFAULT_MESSAGES. */
type AttributeSetMessages = Partial<Record<keyof typeof DEFAULT_MESSAGES, string>>;

interface AttributeSetConfig {
    setName?: string;
    groups?: Array<Omit<GroupRow, 'collapsed' | 'editing' | 'addingAttribute' | 'attrSearch'>>;
    unassigned?: AttributeRow[];
    formKey?: string;
    saveUrl?: string;
    deleteUrl?: string;
    messages?: AttributeSetMessages;
}

interface SaveResponse {
    error?: boolean;
    message?: string;
    url?: string;
}

interface SortableEvent {
    item?: Node | HTMLElement | null;
    from?: Element | null;
    to?: Element | null;
    oldIndex?: number;
    newIndex?: number;
}

interface SortableInstance {
    destroy?: () => void;
}

/**
 * Put a dragged element back where Sortable found it.
 *
 * Sortable moves the DOM; `x-for` owns it. Reordering the array while the DOM
 * is already in the new order leaves Alpine diffing against a tree it did not
 * write, so the revert restores the invariant and the array assignment is what
 * moves the element for real.
 *
 * The index is counted over the children matching `selector`, not over all of
 * them: the container's first child is the `<template>` `x-for` renders from,
 * and Sortable numbers only the draggable items.
 *
 * @param {HTMLElement} container Element the drag started in.
 * @param {HTMLElement} item Element that was dragged.
 * @param {string} selector Selector matching the container's draggable children.
 * @param {number} oldIndex Index the item had among those children before the drag.
 */
function restoreDragged(container: HTMLElement, item: HTMLElement, selector: string, oldIndex: number): void {
    item.remove();
    const siblings = Array.from(container.children).filter((el) => el.matches(selector));
    container.insertBefore(item, siblings[oldIndex] ?? null);
}

/**
 * Move one entry of a list to another index, returning a new array.
 *
 * @param {T[]} list Source list, left untouched.
 * @param {number} from Index to take.
 * @param {number} to Index to insert at.
 * @returns {T[]} The reordered copy, or the source list when the move is a no-op.
 */
function reorder<T>(list: T[], from: number, to: number): T[] {
    if (from === to || from < 0 || from >= list.length) return list;
    const next = list.slice();
    const [moved] = next.splice(from, 1);
    if (moved === undefined) return list;
    next.splice(to, 0, moved);
    return next;
}

/* Test seam: the two pieces of drag handling that are pure and have no Alpine
   or Sortable around them. */
export const __attributeSetDrag = { restoreDragged, reorder };

export function registerAttributeSetEditor(): void {
    const install = (): void => {
        window.Alpine?.data('attributeSetEditor', (config: AttributeSetConfig = {}) => {
            const messages = { ...DEFAULT_MESSAGES, ...(config.messages ?? {}) };

            return {
                setName: config.setName ?? '',
                groups: [] as GroupRow[],
                unassigned: [] as AttributeRow[],
                removedGroups: [] as Array<number | string>,
                unassignedSearch: '',
                saving: false,
                message: '',
                messageError: false,
                sortMode: false,
                _sortables: [] as SortableInstance[],

                init(): void {
                    this.groups = (config.groups ?? []).map((g, index): GroupRow => ({
                        ...g,
                        collapsed: index > 0,
                        editing: false,
                        addingAttribute: false,
                        attrSearch: '',
                    }));
                    this.unassigned = (config.unassigned ?? []).slice();
                },

                filteredUnassigned(search: string): AttributeRow[] {
                    if (!search) return this.unassigned;
                    const q = search.toLowerCase();
                    return this.unassigned.filter((a) =>
                        a.code.toLowerCase().includes(q) || a.label.toLowerCase().includes(q)
                    );
                },

                /* One button for both directions: with every group already shut, the only
                   useful thing it can do is open them again. */
                get allCollapsed(): boolean {
                    return this.groups.length > 0 && this.groups.every((g) => g.collapsed);
                },

                toggleAllGroups(): void {
                    const collapse = !this.allCollapsed;
                    this.groups.forEach((g) => { g.collapsed = collapse; });
                },

                async addGroup(): Promise<void> {
                    // The uniqueness rule moves INTO the dialog. It used to run after a
                    // native prompt returned, and refuse with a second native alert — so a
                    // duplicate name cost the admin the value they typed and two chrome
                    // dialogs to learn why. `validate` keeps the field open with the reason
                    // under it and the name still in it (#90).
                    const taken = (candidate: string): boolean =>
                        this.groups.some((g) => g.name.toLowerCase() === candidate.toLowerCase());

                    const name = await window.Nebula?.prompt?.({
                        title: messages.promptGroup,
                        label: messages.groupNameLabel,
                        confirmText: messages.addGroupAction,
                        validate: (v) => (taken(v) ? messages.groupExists : null),
                    }) ?? null;

                    if (name === null || name === '') return;

                    this.groups.push({
                        id: 'gNEW_' + String(Date.now()),
                        name,
                        sort_order: this.groups.length + 1,
                        attributes: [],
                        collapsed: false,
                        editing: false,
                        addingAttribute: false,
                        attrSearch: '',
                    });
                },

                startEditGroupName(group: GroupRow): void {
                    group.editing = true;
                    this.$nextTick(() => {
                        const input = (this.$el as HTMLElement).querySelector<HTMLInputElement>('input[x-model="group.name"]');
                        input?.focus();
                    });
                },

                async deleteGroup(gIdx: number): Promise<void> {
                    const group = this.groups[gIdx];
                    if (!group) return;
                    if (group.attributes.some((a) => a.is_configurable)) {
                        await window.Nebula?.confirm?.({
                            title: messages.configurableTitle,
                            message: messages.configurableGroup,
                            acknowledge: true,
                        });
                        return;
                    }
                    const hasSystem = group.attributes.some((a) => !a.is_unassignable);
                    if (hasSystem) {
                        // A refusal, not a message: there is nothing to decide and the admin
                        // has to read it before continuing, so it is the admin's own dialog
                        // with one button rather than a toast that leaves on its own.
                        await window.Nebula?.confirm?.({
                            title: messages.systemAttrsTitle,
                            message: messages.systemAttrs,
                            acknowledge: true,
                        });
                        return;
                    }
                    if (group.attributes.length > 0 && !(await window.Nebula?.confirm?.({
                        title: messages.confirmDeleteGroupTitle,
                        message: messages.confirmDeleteGroup,
                        danger: true,
                        confirmText: messages.confirmDeleteGroupAction,
                    }))) {
                        return;
                    }
                    group.attributes.forEach((attr) => {
                        if (attr.is_unassignable) {
                            this.unassigned.push({
                                attribute_id: attr.attribute_id,
                                code: attr.code,
                                label: attr.label,
                                is_user_defined: attr.is_user_defined,
                                entity_id: attr.entity_id,
                            });
                        }
                    });
                    if (typeof group.id === 'number' || (typeof group.id === 'string' && !group.id.startsWith('gNEW_'))) {
                        this.removedGroups.push(group.id);
                    }
                    this.groups.splice(gIdx, 1);
                },

                moveGroup(idx: number, direction: number): void {
                    const newIdx = idx + direction;
                    if (newIdx < 0 || newIdx >= this.groups.length) return;
                    this.groups = reorder(this.groups, idx, newIdx);
                },

                moveAttribute(group: GroupRow, idx: number, direction: number): void {
                    const newIdx = idx + direction;
                    if (newIdx < 0 || newIdx >= group.attributes.length) return;
                    group.attributes = reorder(group.attributes, idx, newIdx);
                },

                // --- Reorder mode ------------------------------------------------

                /*
                 * Nothing here talks to the server. Order is a property of the two arrays
                 * and `save()` already sends each item's index as its position, so a drag
                 * is buffered exactly like a rename or an assignment is.
                 */

                enableSortMode(): void {
                    this.groups.forEach((g) => { g.collapsed = true; });
                    this.sortMode = true;
                    this.$nextTick(() => this._initSortables());
                },

                disableSortMode(): void {
                    this._destroySortables();
                    this.sortMode = false;
                },

                _initSortables(): void {
                    this._destroySortables();
                    if (!window.Sortable) return;
                    const root = this.$root as HTMLElement;

                    const groupList = root.querySelector<HTMLElement>('[data-group-sort-container]');
                    if (groupList) {
                        this._sortables.push(window.Sortable.create(groupList, {
                            handle: '[data-group-drag-handle]',
                            draggable: '[data-group-id]',
                            animation: 150,
                            ghostClass: 'opacity-40',
                            onEnd: (evt) => this._onGroupSortEnd(evt as unknown as SortableEvent),
                        }));
                    }

                    // Collapsed groups still render their attribute list — `x-show` hides it
                    // rather than removing it — so every list can be wired up front and a group
                    // opened during reorder mode is draggable straight away.
                    root.querySelectorAll<HTMLElement>('[data-attr-sort-container]').forEach((el) => {
                        const groupId = el.dataset['attrGroupId'] ?? '';
                        this._sortables.push(window.Sortable!.create(el, {
                            handle: '[data-attr-drag-handle]',
                            draggable: '[data-attr-id]',
                            animation: 150,
                            ghostClass: 'opacity-40',
                            onEnd: (evt) => this._onAttributeSortEnd(groupId, evt as unknown as SortableEvent),
                        }));
                    });
                },

                _destroySortables(): void {
                    for (const instance of this._sortables) {
                        instance?.destroy?.();
                    }
                    this._sortables = [];
                },

                _onGroupSortEnd(evt: SortableEvent): void {
                    const item = evt.item as HTMLElement | null;
                    const from = evt.from as HTMLElement | null;
                    if (!item || !from) return;
                    const oldIndex = evt.oldIndex ?? 0;
                    const newIndex = evt.newIndex ?? 0;
                    restoreDragged(from, item, '[data-group-id]', oldIndex);
                    this.groups = reorder(this.groups, oldIndex, newIndex);
                },

                _onAttributeSortEnd(groupId: string, evt: SortableEvent): void {
                    const item = evt.item as HTMLElement | null;
                    const from = evt.from as HTMLElement | null;
                    if (!item || !from) return;
                    const oldIndex = evt.oldIndex ?? 0;
                    const newIndex = evt.newIndex ?? 0;
                    restoreDragged(from, item, '[data-attr-id]', oldIndex);
                    const group = this.groups.find((g) => String(g.id) === groupId);
                    if (!group) return;
                    group.attributes = reorder(group.attributes, oldIndex, newIndex);
                },

                // --- Assignment ----------------------------------------------------

                assignAttribute(group: GroupRow, attr: AttributeRow): void {
                    this.unassigned = this.unassigned.filter((a) => a.attribute_id !== attr.attribute_id);
                    group.attributes.push({
                        attribute_id: attr.attribute_id,
                        code: attr.code,
                        label: attr.label,
                        entity_id: attr.entity_id ?? 0,
                        is_user_defined: attr.is_user_defined,
                        is_unassignable: true,
                    });
                    group.addingAttribute = false;
                    group.attrSearch = '';
                },

                async unassignAttribute(group: GroupRow, aIdx: number): Promise<void> {
                    const attr = group.attributes[aIdx];
                    if (!attr) return;
                    if (attr.is_configurable) {
                        await window.Nebula?.confirm?.({
                            title: messages.configurableTitle,
                            message: messages.configurableAttr,
                            acknowledge: true,
                        });
                        return;
                    }
                    group.attributes.splice(aIdx, 1);
                    this.unassigned.push({
                        attribute_id: attr.attribute_id,
                        code: attr.code,
                        label: attr.label,
                        is_user_defined: attr.is_user_defined,
                        entity_id: attr.entity_id,
                    });
                },

                async confirmDelete(): Promise<void> {
                    if (await window.Nebula?.confirm?.({
                        title: messages.confirmDeleteSetTitle,
                        message: messages.confirmDeleteSet,
                        danger: true,
                        confirmText: messages.confirmDeleteSetAction,
                    })) {
                        // Core's Set\Delete implements HttpPostActionInterface, so navigating
                        // to the URL answered 404 and the button did nothing.
                        window.Nebula?.postAction?.(config.deleteUrl ?? '');
                    }
                },

                showMessage(msg: string, isError: boolean): void {
                    this.message = msg;
                    this.messageError = isError;
                    window.setTimeout(() => { this.message = ''; }, 4000);
                },

                save(): void {
                    if (!this.setName.trim()) {
                        this.showMessage(messages.nameRequired, true);
                        return;
                    }
                    this.saving = true;

                    const reqGroups: Array<[number | string, string, number]> = [];
                    const reqAttributes: Array<[number | string, number | string, number, number | string]> = [];
                    const reqNotAttributes: Array<number | string> = [];

                    this.groups.forEach((group, gIdx) => {
                        reqGroups.push([group.id, group.name, gIdx + 1]);
                        group.attributes.forEach((attr, aIdx) => {
                            reqAttributes.push([attr.attribute_id, group.id, aIdx + 1, attr.entity_id ?? 0]);
                        });
                    });

                    this.unassigned.forEach((attr) => {
                        if (Number(attr.entity_id ?? 0) > 0) {
                            reqNotAttributes.push(attr.entity_id as number | string);
                        }
                    });

                    const data = {
                        attribute_set_name: this.setName,
                        groups: reqGroups,
                        attributes: reqAttributes,
                        not_attributes: reqNotAttributes,
                        removeGroups: [...new Set(this.removedGroups)],
                    };

                    const formData = new FormData();
                    formData.append('data', JSON.stringify(data));
                    formData.append('form_key', config.formKey ?? '');

                    fetch(config.saveUrl ?? '', {
                        method: 'POST',
                        body: formData,
                    })
                        .then((r) => r.json() as Promise<SaveResponse>)
                        .then((response) => {
                            this.saving = false;
                            if (response.error) {
                                this.showMessage(response.message ?? messages.saveError, true);
                            } else if (response.url) {
                                this.showMessage(messages.saveOk, false);
                                window.setTimeout(() => { window.location.href = response.url as string; }, 1000);
                            }
                        })
                        .catch(() => {
                            this.saving = false;
                            this.showMessage(messages.saveError, true);
                        });
                },
            };
        });
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
