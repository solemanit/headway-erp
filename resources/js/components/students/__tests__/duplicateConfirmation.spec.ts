import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { nextTick } from 'vue';
import { createStudent, updateStudent } from '@/api/students';
import { ApiError } from '@/api/types';
import { useForm } from '@/composables/useForm';
import type { StudentMatch } from '@/types/students';
import {
    possibleDuplicateMatches,
    useDuplicateConfirmation,
    useStudentSave,
} from '../duplicateConfirmation';
import {
    buildCreatePayload,
    buildUpdatePayload,
    emptyStudentForm,
    type StudentFormState,
} from '../studentPayload';

const http = vi.hoisted(() => ({
    get: vi.fn(),
    getPaginated: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    del: vi.fn(),
    postForm: vi.fn(),
}));

const toast = vi.hoisted(() => ({
    success: vi.fn(),
    error: vi.fn(),
    warning: vi.fn(),
    info: vi.fn(),
}));

vi.mock('@/api/http', () => http);
vi.mock('@/composables/useToast', () => ({
    toastApi: toast,
    useToast: () => toast,
}));

const DUPLICATE_MESSAGE =
    'A student with the same name and phone number is already registered. Open the existing record, or confirm that this is a different person to register anyway.';

function match(overrides: Partial<StudentMatch> = {}): StudentMatch {
    return {
        id: 41,
        student_code: 'HIT-2026-50001',
        name: 'Rahim Uddin',
        father_name: 'Abdul Karim',
        phone: '01711223344',
        email: null,
        status: 'active',
        status_label: 'Active',
        registration_date: '2026-06-01',
        photo_url: null,
        matched_on: ['phone', 'name'],
        is_strong: true,
        ...overrides,
    };
}

function duplicateError(matches: unknown = [match()]): ApiError {
    const errors = {
        phone: ['A student with this name and phone number already exists.'],
    };
    return new ApiError({
        status: 422,
        message: DUPLICATE_MESSAGE,
        code: 'possible_duplicate',
        errors,
        data: {
            success: false,
            message: DUPLICATE_MESSAGE,
            code: 'possible_duplicate',
            errors,
            matches,
        },
    });
}

function profileResponse(id: number, message: string) {
    return {
        success: true,
        message,
        data: { id, student_code: 'HIT-2026-00001', name: 'Rahim Uddin' },
    };
}

function filledForm(): StudentFormState {
    return {
        ...emptyStudentForm('2026-12-03'),
        name: 'Rahim Uddin',
        father_name: 'Abdul Karim',
        mother_name: 'Rokeya Begum',
        gender: 'male',
        phone: '01711-223344',
    };
}

describe('possibleDuplicateMatches', () => {
    it('extracts the top-level matches of a possible_duplicate 422', () => {
        const matches = possibleDuplicateMatches(duplicateError());

        expect(matches).toHaveLength(1);
        expect(matches?.[0]?.student_code).toBe('HIT-2026-50001');
    });

    it('ignores other errors', () => {
        expect(
            possibleDuplicateMatches(
                new ApiError({
                    status: 422,
                    message: 'The given data was invalid.',
                    errors: { name: ['The name field is required.'] },
                }),
            ),
        ).toBeNull();
        expect(
            possibleDuplicateMatches(
                new ApiError({
                    status: 409,
                    message: 'Conflict',
                    code: 'possible_duplicate',
                }),
            ),
        ).toBeNull();
        expect(possibleDuplicateMatches(new Error('boom'))).toBeNull();
    });

    it('tolerates a missing or malformed matches list', () => {
        expect(possibleDuplicateMatches(duplicateError(null))).toEqual([]);
        expect(possibleDuplicateMatches(duplicateError('none'))).toEqual([]);
        expect(
            possibleDuplicateMatches(
                duplicateError([match(), { id: 'x' }, null]),
            ),
        ).toHaveLength(1);
    });
});

describe('useDuplicateConfirmation', () => {
    it('opens for a possible duplicate and remembers the confirmation', () => {
        const duplicate = useDuplicateConfirmation();

        expect(duplicate.capture(new Error('other'))).toBe(false);
        expect(duplicate.state.open).toBe(false);

        expect(duplicate.capture(duplicateError())).toBe(true);
        expect(duplicate.state.open).toBe(true);
        expect(duplicate.state.message).toBe(DUPLICATE_MESSAGE);
        expect(duplicate.state.matches).toHaveLength(1);
        expect(duplicate.state.confirmed).toBe(false);

        duplicate.confirm();
        expect(duplicate.state.open).toBe(false);
        expect(duplicate.state.confirmed).toBe(true);

        duplicate.reset();
        expect(duplicate.state.confirmed).toBe(false);
        expect(duplicate.state.matches).toEqual([]);
    });

    it('closes without confirming when dismissed', () => {
        const duplicate = useDuplicateConfirmation();
        duplicate.capture(duplicateError());

        duplicate.dismiss();

        expect(duplicate.state.open).toBe(false);
        expect(duplicate.state.confirmed).toBe(false);
    });
});

describe('useStudentSave (duplicate-confirmation flow)', () => {
    beforeEach(() => {
        for (const fn of [...Object.values(http), ...Object.values(toast)]) {
            fn.mockReset();
        }
    });

    function registration() {
        const form = useForm(filledForm());
        const flow = useStudentSave(form, (data, confirmDuplicate) =>
            createStudent(buildCreatePayload(data, { confirmDuplicate })),
        );
        return { form, flow };
    }

    it('asks for confirmation, then resubmits with confirm_duplicate=1', async () => {
        http.post
            .mockRejectedValueOnce(duplicateError())
            .mockResolvedValueOnce(
                profileResponse(99, 'Student registered successfully.'),
            );
        const { form, flow } = registration();

        await expect(flow.save()).resolves.toBeNull();

        expect(http.post).toHaveBeenCalledTimes(1);
        expect(http.post.mock.calls[0]?.[1]).not.toHaveProperty(
            'confirm_duplicate',
        );
        expect(flow.duplicate.state.open).toBe(true);
        expect(flow.duplicate.state.matches.map((item) => item.id)).toEqual([
            41,
        ]);
        expect(form.error('phone')).toBe(
            'A student with this name and phone number already exists.',
        );
        expect(toast.error).not.toHaveBeenCalled();

        const saved = await flow.confirmAndSave();

        expect(saved?.id).toBe(99);
        expect(http.post).toHaveBeenCalledTimes(2);
        expect(http.post.mock.calls[1]?.[0]).toBe('/students');
        expect(http.post.mock.calls[1]?.[1]).toMatchObject({
            name: 'Rahim Uddin',
            confirm_duplicate: true,
        });
        expect(flow.duplicate.state.open).toBe(false);
        expect(form.hasErrors).toBe(false);
        expect(toast.success).toHaveBeenCalledWith(
            'Student registered successfully.',
        );
    });

    it('keeps the dialog closed when the user reviews the form instead', async () => {
        http.post.mockRejectedValueOnce(duplicateError());
        const { flow } = registration();

        await flow.save();
        flow.duplicate.dismiss();

        expect(flow.duplicate.state.open).toBe(false);
        expect(flow.duplicate.state.confirmed).toBe(false);
    });

    it('withdraws the confirmation when the name or phone changes', async () => {
        const { form, flow } = registration();
        flow.duplicate.capture(duplicateError());
        flow.duplicate.confirm();

        form.data.notes = 'Prefers evening batches.';
        await nextTick();
        expect(flow.duplicate.state.confirmed).toBe(true);

        form.data.phone = '01811-000111';
        await nextTick();
        expect(flow.duplicate.state.confirmed).toBe(false);

        http.post.mockResolvedValueOnce(
            profileResponse(100, 'Student registered successfully.'),
        );
        await flow.save();
        expect(http.post.mock.calls[0]?.[1]).not.toHaveProperty(
            'confirm_duplicate',
        );
    });

    it('does not open the dialog for other failures', async () => {
        http.post.mockRejectedValueOnce(
            new ApiError({ status: 409, message: 'Conflict.' }),
        );
        const { flow } = registration();

        await expect(flow.save()).resolves.toBeNull();

        expect(flow.duplicate.state.open).toBe(false);
        expect(toast.error).toHaveBeenCalledWith('Conflict.');
    });

    it('confirms duplicates on update too (PUT with confirm_duplicate)', async () => {
        http.put
            .mockRejectedValueOnce(duplicateError())
            .mockResolvedValueOnce(
                profileResponse(7, 'Student updated successfully.'),
            );
        const form = useForm(filledForm());
        const flow = useStudentSave(form, (data, confirmDuplicate) =>
            updateStudent(
                7,
                buildUpdatePayload(data, {
                    removePhoto: true,
                    confirmDuplicate,
                }),
            ),
        );

        await flow.save();
        expect(flow.duplicate.state.open).toBe(true);

        await flow.confirmAndSave();

        expect(http.put).toHaveBeenCalledTimes(2);
        expect(http.put.mock.calls[1]?.[0]).toBe('/students/7');
        expect(http.put.mock.calls[1]?.[1]).toMatchObject({
            remove_photo: true,
            confirm_duplicate: true,
        });
        expect(http.put.mock.calls[1]?.[1]).not.toHaveProperty('status');
    });
});
