import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { STATUS_TONES, statusTone } from '@/utils/status';
import StatusBadge from '../StatusBadge.vue';

describe('status tone map', () => {
    it.each([
        ['active', 'success'],
        ['paid', 'success'],
        ['completed', 'success'],
        ['approved', 'success'],
        ['posted', 'success'],
        ['present', 'success'],
        ['open', 'success'],
        ['pending', 'warning'],
        ['pending_approval', 'warning'],
        ['partially_paid', 'warning'],
        ['on_leave', 'warning'],
        ['late', 'warning'],
        ['reversed', 'warning'],
        ['unpaid', 'error'],
        ['overdue', 'error'],
        ['cancelled', 'error'],
        ['rejected', 'error'],
        ['voided', 'error'],
        ['suspended', 'error'],
        ['absent', 'error'],
        ['failed', 'error'],
        ['upcoming', 'info'],
        ['transferred', 'info'],
        ['excused', 'info'],
        ['leave', 'info'],
        ['draft', 'gray'],
        ['inactive', 'gray'],
        ['archived', 'gray'],
        ['closed', 'gray'],
        ['not_required', 'gray'],
        ['graduated', 'brand'],
    ])('%s → %s', (status, tone) => {
        expect(statusTone(status)).toBe(tone);
    });

    it('covers every status enum value from ARCHITECTURE §6.4', () => {
        const statuses = [
            // UserStatus, LoginStatus
            'active',
            'inactive',
            'success',
            'failed',
            'blocked',
            'logout',
            // EmploymentStatus
            'on_leave',
            'resigned',
            'terminated',
            // CourseStatus
            'draft',
            'archived',
            // DiscountStatus
            'not_required',
            'pending',
            'approved',
            'rejected',
            // BatchStatus
            'upcoming',
            'running',
            'completed',
            'cancelled',
            // StudentStatus
            'suspended',
            'graduated',
            // EnrollmentStatus
            'pending_approval',
            'transferred',
            // InvoiceStatus / InstallmentStatus / PaymentStatus
            'unpaid',
            'partially_paid',
            'paid',
            'overdue',
            'voided',
            // JournalStatus / PeriodStatus
            'posted',
            'reversed',
            'open',
            'closed',
            // Attendance
            'present',
            'absent',
            'late',
            'excused',
            'half_day',
            'leave',
            'holiday',
            // Reminders
            'manual',
            'sent',
            'skipped',
        ];
        for (const status of statuses) {
            expect(STATUS_TONES[status], status).toBeDefined();
        }
    });

    it('falls back to gray for unknown or empty values', () => {
        expect(statusTone('something_new')).toBe('gray');
        expect(statusTone(null)).toBe('gray');
        expect(statusTone('PAID')).toBe('success');
    });
});

describe('StatusBadge', () => {
    it('humanises the status and applies the tone', () => {
        const wrapper = mount(StatusBadge, {
            props: { status: 'partially_paid' },
        });

        expect(wrapper.text()).toBe('Partially Paid');
        expect(wrapper.attributes('data-tone')).toBe('warning');
        expect(wrapper.classes()).toContain('bg-warning-50');
    });

    it('prefers the API label and an explicit tone', () => {
        const wrapper = mount(StatusBadge, {
            props: { status: 'unpaid', label: 'Due', tone: 'info' },
        });

        expect(wrapper.text()).toBe('Due');
        expect(wrapper.attributes('data-tone')).toBe('info');
    });

    it('renders a dash for a missing status', () => {
        const wrapper = mount(StatusBadge, { props: { status: null } });

        expect(wrapper.text()).toBe('—');
        expect(wrapper.attributes('data-tone')).toBe('gray');
    });
});
