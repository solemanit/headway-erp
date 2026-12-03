import { refDebounced, useDebounceFn } from '@vueuse/core';
import type { Ref } from 'vue';

export const DEFAULT_DEBOUNCE_MS = 300;

/** A ref that follows `source` after `delay` ms of inactivity. */
export function useDebounce<T>(
    source: Ref<T>,
    delay: number = DEFAULT_DEBOUNCE_MS,
): Readonly<Ref<T>> {
    return refDebounced(source, delay);
}

/** Debounced function (trailing call wins). */
export function useDebouncedFn<Args extends unknown[]>(
    fn: (...args: Args) => unknown,
    delay: number = DEFAULT_DEBOUNCE_MS,
): (...args: Args) => void {
    const debounced = useDebounceFn(fn, delay);

    return (...args: Args) => {
        void debounced(...args);
    };
}
