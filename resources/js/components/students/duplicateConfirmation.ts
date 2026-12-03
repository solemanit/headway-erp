import { reactive, watch } from 'vue';
import { isApiError, type ApiResponse } from '@/api/types';
import type { UseForm } from '@/composables/useForm';
import type { StudentMatch, StudentProfile } from '@/types/students';
import type { StudentFormState } from './studentPayload';

/** Error code of the 422 returned when a student with the same name and phone exists. */
export const POSSIBLE_DUPLICATE_CODE = 'possible_duplicate';

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function isMatch(value: unknown): value is StudentMatch {
    return (
        isRecord(value) &&
        typeof value.id === 'number' &&
        typeof value.student_code === 'string' &&
        typeof value.name === 'string'
    );
}

/**
 * The matching students of a 422 `possible_duplicate` error (the http layer
 * keeps the raw body in `error.data`, where the API puts a top-level
 * `matches` array), or null for any other error.
 */
export function possibleDuplicateMatches(
    error: unknown,
): StudentMatch[] | null {
    if (
        !isApiError(error) ||
        error.status !== 422 ||
        error.code !== POSSIBLE_DUPLICATE_CODE
    ) {
        return null;
    }
    const matches = isRecord(error.data) ? error.data.matches : undefined;

    return Array.isArray(matches) ? matches.filter(isMatch) : [];
}

export interface DuplicateConfirmationState {
    /** The confirmation dialog is visible. */
    open: boolean;
    matches: StudentMatch[];
    /** The API's explanation. */
    message: string;
    /** The user confirmed: the next submission sends confirm_duplicate=1. */
    confirmed: boolean;
}

export interface DuplicateConfirmation {
    state: DuplicateConfirmationState;
    /** Opens the dialog when `error` is a possible duplicate; returns whether it was. */
    capture: (error: unknown) => boolean;
    /** The user chose to save anyway. */
    confirm: () => void;
    /** Close the dialog without confirming. */
    dismiss: () => void;
    /** Forget any confirmation (e.g. after the name or phone changed). */
    reset: () => void;
}

export function useDuplicateConfirmation(): DuplicateConfirmation {
    const state = reactive<DuplicateConfirmationState>({
        open: false,
        matches: [],
        message: '',
        confirmed: false,
    });

    function capture(error: unknown): boolean {
        const matches = possibleDuplicateMatches(error);
        if (matches === null) {
            return false;
        }
        state.matches = matches;
        state.message = isApiError(error) ? error.message : '';
        state.confirmed = false;
        state.open = true;

        return true;
    }

    function confirm(): void {
        state.confirmed = true;
        state.open = false;
    }

    function dismiss(): void {
        state.open = false;
    }

    function reset(): void {
        state.open = false;
        state.confirmed = false;
        state.matches = [];
        state.message = '';
    }

    return { state, capture, confirm, dismiss, reset };
}

export type StudentSender = (
    data: StudentFormState,
    confirmDuplicate: boolean,
) => Promise<ApiResponse<StudentProfile>>;

export interface StudentSave {
    duplicate: DuplicateConfirmation;
    /** Submit the form; resolves the saved profile, or null when it failed. */
    save: () => Promise<StudentProfile | null>;
    /** "Save anyway" from the duplicate dialog: resubmit with confirm_duplicate=1. */
    confirmAndSave: () => Promise<StudentProfile | null>;
}

/**
 * Registration/update submission with the duplicate-confirmation flow:
 * a 422 `possible_duplicate` opens the dialog listing the matches; confirming
 * resubmits with confirm_duplicate=1. Changing the name or phone afterwards
 * withdraws the confirmation, so a new identity is checked again.
 */
export function useStudentSave(
    form: UseForm<StudentFormState>,
    send: StudentSender,
): StudentSave {
    const duplicate = useDuplicateConfirmation();

    // Compared as one string so whitespace-only edits keep the confirmation.
    watch(
        () => `${form.data.name.trim()}\n${form.data.phone.trim()}`,
        () => {
            if (duplicate.state.confirmed) {
                duplicate.reset();
            }
        },
    );

    async function save(): Promise<StudentProfile | null> {
        const result = await form.submit(
            (data) => send(data as StudentFormState, duplicate.state.confirmed),
            {
                onError: (error) => {
                    duplicate.capture(error);
                },
            },
        );

        return result?.data ?? null;
    }

    function confirmAndSave(): Promise<StudentProfile | null> {
        duplicate.confirm();

        return save();
    }

    return { duplicate, save, confirmAndSave };
}
