import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import type { StudentDuplicateCheck } from '@/types/students';
import { useStudentDuplicateCheck } from '../useStudentDuplicateCheck';

const api = vi.hoisted(() => ({ checkStudentDuplicates: vi.fn() }));

vi.mock('@/api/students', () => api);

function result(hasMatches: boolean): { data: StudentDuplicateCheck } {
    return {
        data: {
            has_matches: hasMatches,
            requires_confirmation: hasMatches,
            matches: hasMatches
                ? [
                      {
                          id: 41,
                          student_code: 'HIT-2026-50001',
                          name: 'Rahim Uddin',
                          father_name: null,
                          phone: '01711223344',
                          email: null,
                          status: 'active',
                          status_label: 'Active',
                          registration_date: '2026-06-01',
                          photo_url: null,
                          matched_on: ['phone', 'name'],
                          is_strong: true,
                      },
                  ]
                : [],
        },
    };
}

const form = { name: 'Rahim Uddin', phone: '01711-223344', email: '' };

describe('useStudentDuplicateCheck', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        api.checkStudentDuplicates.mockReset();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('debounces the check and exposes the matches', async () => {
        api.checkStudentDuplicates.mockResolvedValue(result(true));
        const check = useStudentDuplicateCheck({ excludeId: () => 7 });

        check.schedule(form);
        expect(api.checkStudentDuplicates).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(400);

        expect(api.checkStudentDuplicates).toHaveBeenCalledTimes(1);
        expect(api.checkStudentDuplicates.mock.calls[0]?.[0]).toEqual({
            phone: '01711-223344',
            name: 'Rahim Uddin',
            exclude_id: 7,
        });
        expect(check.result.value?.matches).toHaveLength(1);
        expect(check.checking.value).toBe(false);
    });

    it('skips a check for an unchanged query', async () => {
        api.checkStudentDuplicates.mockResolvedValue(result(true));
        const check = useStudentDuplicateCheck();

        check.schedule(form);
        await vi.advanceTimersByTimeAsync(400);
        check.schedule({ ...form });
        await vi.advanceTimersByTimeAsync(400);

        expect(api.checkStudentDuplicates).toHaveBeenCalledTimes(1);

        check.schedule({ ...form, email: 'rahim@example.com' });
        await vi.advanceTimersByTimeAsync(400);
        expect(api.checkStudentDuplicates).toHaveBeenCalledTimes(2);
    });

    it('shows nothing when there are no matches or the check fails', async () => {
        api.checkStudentDuplicates.mockResolvedValueOnce(result(false));
        const check = useStudentDuplicateCheck();

        check.schedule(form);
        await vi.advanceTimersByTimeAsync(400);
        expect(check.result.value).toBeNull();

        api.checkStudentDuplicates.mockRejectedValueOnce(new Error('offline'));
        check.schedule({ ...form, phone: '01811000111' });
        await vi.advanceTimersByTimeAsync(400);
        expect(check.result.value).toBeNull();
    });

    it('clears the warning when the phone and email are no longer usable', async () => {
        api.checkStudentDuplicates.mockResolvedValue(result(true));
        const check = useStudentDuplicateCheck();

        check.schedule(form);
        await vi.advanceTimersByTimeAsync(400);
        expect(check.result.value).not.toBeNull();

        check.schedule({ name: 'Rahim Uddin', phone: '017', email: '' });
        expect(check.result.value).toBeNull();
        await vi.advanceTimersByTimeAsync(400);
        expect(api.checkStudentDuplicates).toHaveBeenCalledTimes(1);
    });
});
