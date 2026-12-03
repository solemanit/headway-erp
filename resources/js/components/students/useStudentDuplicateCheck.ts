import {
    getCurrentScope,
    onScopeDispose,
    ref,
    shallowRef,
    type Ref,
} from 'vue';
import { checkStudentDuplicates } from '@/api/students';
import type { StudentDuplicateCheck } from '@/types/students';
import { duplicateCheckParams, type StudentFormState } from './studentPayload';

export interface StudentDuplicateCheckState {
    /** Latest result with at least one match, or null. */
    result: Readonly<Ref<StudentDuplicateCheck | null>>;
    checking: Readonly<Ref<boolean>>;
    /** Schedule a (debounced) check for the current phone/email/name. */
    schedule: (
        form: Pick<StudentFormState, 'name' | 'phone' | 'email'>,
    ) => void;
    /** Drop the warning and any pending check. */
    clear: () => void;
}

/**
 * Early duplicate warning for the registration/edit form: when the phone or
 * email field loses focus, GET /students/check-duplicate runs (debounced, the
 * previous request aborted, identical queries skipped). Failures are silent.
 */
export function useStudentDuplicateCheck(
    options: {
        excludeId?: () => number | null | undefined;
        delay?: number;
    } = {},
): StudentDuplicateCheckState {
    const delay = options.delay ?? 400;
    const result = shallowRef<StudentDuplicateCheck | null>(null);
    const checking = ref(false);
    let lastKey: string | null = null;
    let pendingKey: string | null = null;
    let inflightKey: string | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | null = null;

    function cancel(): void {
        clearTimeout(timer);
        timer = undefined;
        pendingKey = null;
        controller?.abort();
        controller = null;
        inflightKey = null;
        checking.value = false;
    }

    function clear(): void {
        cancel();
        lastKey = null;
        result.value = null;
    }

    async function run(
        params: NonNullable<ReturnType<typeof duplicateCheckParams>>,
        key: string,
    ): Promise<void> {
        controller?.abort();
        const current = new AbortController();
        controller = current;
        inflightKey = key;
        checking.value = true;
        try {
            const response = await checkStudentDuplicates(params, {
                signal: current.signal,
            });
            if (current.signal.aborted) {
                return;
            }
            lastKey = key;
            result.value = response.data.has_matches ? response.data : null;
        } catch {
            if (!current.signal.aborted) {
                // Validation/permission/network failures: no warning, retry next time.
                lastKey = null;
                result.value = null;
            }
        } finally {
            if (controller === current) {
                controller = null;
                inflightKey = null;
                checking.value = false;
            }
        }
    }

    function schedule(
        form: Pick<StudentFormState, 'name' | 'phone' | 'email'>,
    ): void {
        const params = duplicateCheckParams(form, options.excludeId?.());
        if (!params) {
            clear();
            return;
        }
        const key = JSON.stringify(params);
        if (key === lastKey || key === pendingKey || key === inflightKey) {
            return;
        }
        clearTimeout(timer);
        pendingKey = key;
        timer = setTimeout(() => {
            pendingKey = null;
            void run(params, key);
        }, delay);
    }

    if (getCurrentScope()) {
        onScopeDispose(cancel);
    }

    return { result, checking, schedule, clear };
}
