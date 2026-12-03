import { reactive, ref, type Ref } from 'vue';

export interface OrderedItem {
    id: number;
    sort_order: number;
}

/** Copy of `items` with the item at `from` moved to `to` (clamped to the list). */
export function moveItem<T>(items: readonly T[], from: number, to: number): T[] {
    const next = [...items];
    if (from < 0 || from >= next.length) {
        return next;
    }
    const target = Math.max(0, Math.min(next.length - 1, to));
    if (target === from) {
        return next;
    }
    const [item] = next.splice(from, 1);
    next.splice(target, 0, item as T);

    return next;
}

/** Renumbers sort_order 1…n to match the array order (unchanged items are kept as is). */
export function withSortOrder<T extends OrderedItem>(items: readonly T[]): T[] {
    return items.map((item, index) =>
        item.sort_order === index + 1
            ? item
            : { ...item, sort_order: index + 1 },
    );
}

export interface ModuleReorderOptions<T extends OrderedItem> {
    /** The list shown on screen; replaced optimistically and on rollback. */
    items: Ref<T[]>;
    /** Saves the complete id order; may resolve with the server's list. */
    persist: (ids: number[]) => Promise<T[] | null | undefined | void>;
    /** Called after a failed save, once the previous order is restored. */
    onError?: (error: unknown) => void;
    /** Called right after the optimistic move (e.g. for a live-region announcement). */
    onMoved?: (item: T, position: number, total: number) => void;
}

export interface ModuleReorder {
    /** True while a new order is being saved (further moves are refused). */
    readonly saving: boolean;
    /** Resolves true when the new order was saved, false when refused or rolled back. */
    move: (from: number, to: number) => Promise<boolean>;
    moveUp: (index: number) => Promise<boolean>;
    moveDown: (index: number) => Promise<boolean>;
}

/**
 * Optimistic reordering for course modules: the list changes immediately,
 * the full id order is persisted (POST /courses/{id}/modules/reorder) and
 * the previous order is restored when the request fails.
 */
export function useModuleReorder<T extends OrderedItem>(
    options: ModuleReorderOptions<T>,
): ModuleReorder {
    const saving = ref(false);

    async function move(from: number, to: number): Promise<boolean> {
        const previous = options.items.value;
        const outOfRange = (index: number): boolean =>
            !Number.isInteger(index) || index < 0 || index >= previous.length;
        if (saving.value || from === to || outOfRange(from) || outOfRange(to)) {
            return false;
        }

        const next = withSortOrder(moveItem(previous, from, to));
        options.items.value = next;
        saving.value = true;
        const moved = next[to];
        if (moved) {
            options.onMoved?.(moved, to + 1, next.length);
        }

        try {
            const confirmed = await options.persist(next.map((item) => item.id));
            if (Array.isArray(confirmed) && confirmed.length === next.length) {
                options.items.value = confirmed;
            }
            return true;
        } catch (error: unknown) {
            options.items.value = previous;
            options.onError?.(error);
            return false;
        } finally {
            saving.value = false;
        }
    }

    return reactive({
        saving,
        move,
        moveUp: (index: number) => move(index, index - 1),
        moveDown: (index: number) => move(index, index + 1),
    }) as ModuleReorder;
}
