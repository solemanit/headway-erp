import { ref, shallowRef, type Ref } from 'vue';
import { ApiError, isApiError } from '@/api/types';

export interface UseAsyncOptions<T> {
    /** Run once immediately (only for functions without arguments). */
    immediate?: boolean;
    initialData?: T;
    onSuccess?: (data: T) => void;
    onError?: (error: ApiError) => void;
}

export interface UseAsync<T, Args extends unknown[]> {
    data: Ref<T | undefined>;
    error: Ref<ApiError | null>;
    loading: Ref<boolean>;
    /** Runs the function; returns its result, or undefined when it failed or was superseded. */
    execute: (...args: Args) => Promise<T | undefined>;
    /** Re-runs with the last arguments. */
    reload: () => Promise<T | undefined>;
}

/**
 * Track loading/error/data for an async function (detail pages, widgets).
 * Only the latest call updates state, so fast re-fetches never show stale data.
 *
 * const course = useAsync((id: number) => getCourse(id).then((r) => r.data));
 * onMounted(() => course.execute(props.id));
 */
export function useAsync<T, Args extends unknown[] = []>(
    fn: (...args: Args) => Promise<T>,
    options: UseAsyncOptions<T> = {},
): UseAsync<T, Args> {
    const data = shallowRef<T | undefined>(options.initialData) as Ref<
        T | undefined
    >;
    const error = ref(null) as Ref<ApiError | null>;
    const loading = ref(false);
    let callId = 0;
    let lastArgs: Args | null = null;

    async function execute(...args: Args): Promise<T | undefined> {
        callId += 1;
        const id = callId;
        lastArgs = args;
        loading.value = true;
        error.value = null;

        try {
            const result = await fn(...args);
            if (id !== callId) {
                return undefined;
            }
            data.value = result;
            options.onSuccess?.(result);
            return result;
        } catch (caught: unknown) {
            if (id !== callId) {
                return undefined;
            }
            const apiError = isApiError(caught)
                ? caught
                : new ApiError({
                      status: 0,
                      message:
                          caught instanceof Error
                              ? caught.message
                              : 'Something went wrong.',
                  });
            error.value = apiError;
            options.onError?.(apiError);
            return undefined;
        } finally {
            if (id === callId) {
                loading.value = false;
            }
        }
    }

    function reload(): Promise<T | undefined> {
        return execute(...((lastArgs ?? []) as Args));
    }

    if (options.immediate) {
        void execute(...([] as unknown as Args));
    }

    return { data, error, loading, execute, reload };
}
