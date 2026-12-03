import { describe, expect, it } from 'vite-plus/test';
import { toFormData } from '@/api/http';
import type { Student } from '@/types/students';
import { isPositiveAmount, statusRequiresReason } from '../studentOptions';
import {
    blankToNull,
    buildCreatePayload,
    buildUpdatePayload,
    duplicateCheckParams,
    emptyStudentForm,
    profileFields,
    resolvedPermanentAddress,
    studentToForm,
    type StudentFormState,
} from '../studentPayload';

function filled(overrides: Partial<StudentFormState> = {}): StudentFormState {
    return {
        ...emptyStudentForm('2026-12-03'),
        name: '  Rahim Uddin ',
        father_name: ' Abdul Karim',
        mother_name: 'Rokeya Begum ',
        gender: 'male',
        date_of_birth: '2002-05-14',
        phone: ' 01711-223344 ',
        alt_phone: '   ',
        email: ' Rahim.Uddin@Example.COM ',
        present_address: 'House 12, Road 5, Dhanmondi, Dhaka',
        permanent_address: 'Village Charpara, Mymensingh',
        emergency_contact_name: 'Abdul Karim',
        emergency_contact_phone: '01911-223344',
        emergency_contact_relation: 'Father',
        notes: '',
        ...overrides,
    };
}

function student(overrides: Partial<Student> = {}): Student {
    return {
        id: 7,
        student_code: 'HIT-2026-00007',
        name: 'Mitu Akter',
        father_name: 'Nurul Islam',
        mother_name: null,
        phone: '01811000111',
        alt_phone: null,
        email: null,
        gender: 'female',
        gender_label: 'Female',
        date_of_birth: null,
        age: null,
        present_address: 'Mirpur 10, Dhaka',
        permanent_address: 'Mirpur 10, Dhaka',
        emergency_contact_name: null,
        emergency_contact_phone: null,
        emergency_contact_relation: null,
        registration_date: '2026-02-10',
        status: 'suspended',
        status_label: 'Suspended',
        notes: null,
        photo_url: '/api/v1/students/7/photo?v=abc',
        created_at: '2026-02-10T10:00:00+06:00',
        updated_at: '2026-02-10T10:00:00+06:00',
        ...overrides,
    };
}

function photo(): File {
    return new File(['png-bytes'], 'mitu.png', { type: 'image/png' });
}

describe('student form state', () => {
    it('starts a registration with today, active status and no gender', () => {
        const form = emptyStudentForm('2026-12-03');

        expect(form.registration_date).toBe('2026-12-03');
        expect(form.status).toBe('active');
        expect(form.gender).toBeNull();
        expect(form.same_address).toBe(false);
        expect(form.name).toBe('');
    });

    it('maps a student to editable strings and detects identical addresses', () => {
        const form = studentToForm(student());

        expect(form.mother_name).toBe('');
        expect(form.email).toBe('');
        expect(form.alt_phone).toBe('');
        expect(form.gender).toBe('female');
        expect(form.status).toBe('suspended');
        expect(form.same_address).toBe(true);

        expect(
            studentToForm(student({ permanent_address: 'Comilla' }))
                .same_address,
        ).toBe(false);
        expect(
            studentToForm(
                student({ present_address: null, permanent_address: null }),
            ).same_address,
        ).toBe(false);
    });

    it('trims text, lower-cases the email and sends blanks as null', () => {
        const fields = profileFields(filled());

        expect(fields.name).toBe('Rahim Uddin');
        expect(fields.father_name).toBe('Abdul Karim');
        expect(fields.mother_name).toBe('Rokeya Begum');
        expect(fields.phone).toBe('01711-223344');
        expect(fields.alt_phone).toBeNull();
        expect(fields.email).toBe('rahim.uddin@example.com');
        expect(fields.notes).toBeNull();
        expect(fields.registration_date).toBe('2026-12-03');
        expect(blankToNull(null)).toBeNull();
        expect(blankToNull(' x ')).toBe('x');
    });
});

describe('address copy', () => {
    it('copies the present address when "same as present" is ticked', () => {
        const form = filled({
            same_address: true,
            present_address: '  Flat 4B, Mirpur 10, Dhaka ',
            permanent_address: 'Old permanent address',
        });

        expect(resolvedPermanentAddress(form)).toBe(
            'Flat 4B, Mirpur 10, Dhaka',
        );
        expect(buildCreatePayload(form).permanent_address).toBe(
            'Flat 4B, Mirpur 10, Dhaka',
        );
        expect(buildUpdatePayload(form).permanent_address).toBe(
            'Flat 4B, Mirpur 10, Dhaka',
        );
    });

    it('keeps the typed permanent address otherwise', () => {
        const form = filled({ same_address: false });

        expect(buildCreatePayload(form).permanent_address).toBe(
            'Village Charpara, Mymensingh',
        );
        expect(
            buildCreatePayload(
                filled({ same_address: false, permanent_address: '  ' }),
            ).permanent_address,
        ).toBeNull();
    });

    it('sends null when both addresses are blank', () => {
        const form = filled({
            same_address: true,
            present_address: '',
            permanent_address: 'stale',
        });

        expect(buildCreatePayload(form).present_address).toBeNull();
        expect(buildCreatePayload(form).permanent_address).toBeNull();
    });
});

describe('registration payload', () => {
    it('includes the status but no photo or confirmation by default', () => {
        const payload = buildCreatePayload(filled({ status: 'graduated' }));

        expect(payload.status).toBe('graduated');
        expect(payload).not.toHaveProperty('photo');
        expect(payload).not.toHaveProperty('confirm_duplicate');
        expect(payload).not.toHaveProperty('remove_photo');
    });

    it('attaches the photo and the duplicate confirmation', () => {
        const file = photo();
        const payload = buildCreatePayload(filled(), {
            photo: file,
            confirmDuplicate: true,
        });

        expect(payload.photo).toBe(file);
        expect(payload.confirm_duplicate).toBe(true);
    });

    it('builds the multipart body Laravel expects', () => {
        const file = photo();
        const form = toFormData({
            ...buildCreatePayload(filled({ same_address: true }), {
                photo: file,
                confirmDuplicate: true,
            }),
        });

        expect((form.get('photo') as File).name).toBe(file.name);
        expect(form.get('confirm_duplicate')).toBe('1');
        expect(form.get('status')).toBe('active');
        expect(form.get('name')).toBe('Rahim Uddin');
        expect(form.get('permanent_address')).toBe(
            'House 12, Road 5, Dhanmondi, Dhaka',
        );
        // Blank optional fields become empty strings (null on the server).
        expect(form.get('alt_phone')).toBe('');
    });
});

describe('update payload', () => {
    it('never sends the status (it has its own endpoint)', () => {
        expect(buildUpdatePayload(filled())).not.toHaveProperty('status');
    });

    it('sends remove_photo when the current photo is removed', () => {
        const payload = buildUpdatePayload(filled(), { removePhoto: true });

        expect(payload.remove_photo).toBe(true);
        expect(payload).not.toHaveProperty('photo');
        expect(toFormData({ ...payload }).get('remove_photo')).toBe('1');
    });

    it('sends only the new photo when one is chosen (never both)', () => {
        const file = photo();
        const payload = buildUpdatePayload(filled(), {
            photo: file,
            removePhoto: true,
        });

        expect(payload.photo).toBe(file);
        expect(payload).not.toHaveProperty('remove_photo');
    });

    it('omits photo fields when the photo is unchanged', () => {
        const payload = buildUpdatePayload(filled(), {
            photo: null,
            removePhoto: false,
        });

        expect(payload).not.toHaveProperty('photo');
        expect(payload).not.toHaveProperty('remove_photo');
        expect(payload).not.toHaveProperty('confirm_duplicate');
    });

    it('sends confirm_duplicate after the user confirmed', () => {
        expect(
            buildUpdatePayload(filled(), { confirmDuplicate: true })
                .confirm_duplicate,
        ).toBe(true);
    });
});

describe('duplicate check query', () => {
    it('needs a phone with at least 6 digits or a complete email', () => {
        expect(
            duplicateCheckParams({ name: 'Rahim', phone: '01-7', email: '' }),
        ).toBeNull();
        expect(
            duplicateCheckParams({
                name: 'Rahim',
                phone: '',
                email: 'rahim@',
            }),
        ).toBeNull();
        expect(
            duplicateCheckParams({ name: '', phone: ' 017112 ', email: '' }),
        ).toEqual({ phone: '017112' });
    });

    it('sends phone, lower-cased email, name and the student being edited', () => {
        expect(
            duplicateCheckParams(
                {
                    name: ' Rahim Uddin ',
                    phone: '01711-223344',
                    email: ' Rahim@Example.com ',
                },
                7,
            ),
        ).toEqual({
            phone: '01711-223344',
            email: 'rahim@example.com',
            name: 'Rahim Uddin',
            exclude_id: 7,
        });
    });

    it('checks by email alone when the phone is incomplete', () => {
        expect(
            duplicateCheckParams({
                name: '',
                phone: '017',
                email: 'mitu@example.com',
            }),
        ).toEqual({ email: 'mitu@example.com' });
    });
});

describe('status and money helpers', () => {
    it('requires a reason only to suspend or deactivate', () => {
        expect(statusRequiresReason('suspended')).toBe(true);
        expect(statusRequiresReason('inactive')).toBe(true);
        expect(statusRequiresReason('active')).toBe(false);
        expect(statusRequiresReason('graduated')).toBe(false);
        expect(statusRequiresReason(null)).toBe(false);
    });

    it('flags positive due amounts for display only', () => {
        expect(isPositiveAmount('8500.50')).toBe(true);
        expect(isPositiveAmount('0.01')).toBe(true);
        expect(isPositiveAmount('0.00')).toBe(false);
        expect(isPositiveAmount(null)).toBe(false);
        expect(isPositiveAmount(undefined)).toBe(false);
    });
});
