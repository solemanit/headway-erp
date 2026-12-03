import { readonly, ref } from 'vue';

const active = ref(false);
const visible = ref(false);
let showTimer: ReturnType<typeof setTimeout> | undefined;
let hideTimer: ReturnType<typeof setTimeout> | undefined;

/** Start the slim top progress bar (shown only if navigation takes > 120 ms). */
export function startRouteProgress(): void {
    clearTimeout(hideTimer);
    clearTimeout(showTimer);
    active.value = true;
    showTimer = setTimeout(() => {
        if (active.value) {
            visible.value = true;
        }
    }, 120);
}

/** Finish the progress bar (fades out). */
export function finishRouteProgress(): void {
    clearTimeout(showTimer);
    active.value = false;
    hideTimer = setTimeout(() => {
        visible.value = false;
    }, 250);
}

export function useRouteProgress(): {
    active: Readonly<typeof active>;
    visible: Readonly<typeof visible>;
} {
    return { active: readonly(active), visible: readonly(visible) };
}
