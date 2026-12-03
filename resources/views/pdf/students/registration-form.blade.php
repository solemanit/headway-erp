{{--
    Student Registration Form — GET /api/v1/students/{student}/registration-pdf
    (App\Services\Students\StudentRegistrationFormService).

    Variables: $student (App\Models\Student), $photo (base64 data URI of the
    private photo, or null), $enrollments (enrollments with course and batch,
    oldest first), plus the shared pdf.* variables ($institute, $currencyCode,
    $dateFormat, $generatedAt, $generatedBy).
--}}
@extends('pdf.layouts.document')

@php
    $formatDate = fn ($value): string => $value !== null ? $value->format($dateFormat) : '—';
    $orDash = fn (?string $value): string => filled($value) ? $value : '—';
    $dateOfBirth = $student->date_of_birth !== null
        ? $formatDate($student->date_of_birth).' ('.(int) $student->date_of_birth->diffInYears(today()).' years)'
        : '—';
@endphp

@section('title', $title)

@section('subtitle', 'Personal, guardian and course enrollment details')

@section('meta')
    <div>Student ID: <strong>{{ $student->student_code }}</strong></div>
    <div>Registration Date: <strong>{{ $formatDate($student->registration_date) }}</strong></div>
    <div>Status: <strong>{{ $student->status->label() }}</strong></div>
@endsection

@push('styles')
    <style>
        .section-title {
            margin: 12pt 0 5pt 0;
            padding: 3pt 6pt;
            background-color: #f2f4f7;
            border-left: 2.5pt solid #465fff;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.5pt;
            text-transform: uppercase;
            color: #344054;
        }

        .section-title.first {
            margin-top: 0;
        }

        table.layout {
            width: 100%;
        }

        table.layout td.layout-main {
            vertical-align: top;
            padding-right: 12pt;
        }

        table.layout td.layout-photo {
            width: 106pt;
            vertical-align: top;
        }

        table.photo-frame {
            width: 104pt;
            height: 128pt;
            border: 0.75pt solid #98a2b3;
        }

        table.photo-frame td {
            height: 124pt;
            padding: 2pt;
            text-align: center;
            vertical-align: middle;
        }

        table.photo-frame img {
            max-width: 98pt;
            max-height: 122pt;
        }

        .photo-placeholder {
            font-size: 7pt;
            line-height: 1.5;
            color: #98a2b3;
        }

        table.form-grid {
            width: 100%;
        }

        table.form-grid td {
            padding: 4pt 6pt 4pt 0;
            vertical-align: top;
        }

        table.form-grid td.label {
            width: 17%;
            font-size: 7.5pt;
            color: #667085;
        }

        table.form-grid td.value {
            border-bottom: 0.5pt dotted #98a2b3;
            font-weight: bold;
        }

        table.form-grid td.gap {
            width: 3%;
        }

        .course-name {
            font-size: 7pt;
            color: #667085;
        }

        .declaration {
            margin-top: 14pt;
            padding: 8pt 10pt;
            border: 0.5pt solid #d0d5dd;
            background-color: #fcfcfd;
            font-size: 8pt;
            line-height: 1.6;
            text-align: justify;
        }

        .declaration-title {
            margin-bottom: 3pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5pt;
            color: #344054;
        }
    </style>
@endpush

@section('content')
    <table class="layout">
        <tr>
            <td class="layout-main">
                <div class="section-title first">Personal Information</div>
                <table class="form-grid">
                    <tr>
                        <td class="label">Full Name</td>
                        <td class="value" colspan="4">{{ $student->name }}</td>
                    </tr>
                    <tr>
                        <td class="label">Gender</td>
                        <td class="value">{{ $student->gender->label() }}</td>
                        <td class="gap"></td>
                        <td class="label">Date of Birth</td>
                        <td class="value">{{ $dateOfBirth }}</td>
                    </tr>
                    <tr>
                        <td class="label">Mobile</td>
                        <td class="value">{{ $student->phone }}</td>
                        <td class="gap"></td>
                        <td class="label">Alt. Mobile</td>
                        <td class="value">{{ $orDash($student->alt_phone) }}</td>
                    </tr>
                    <tr>
                        <td class="label">Email</td>
                        <td class="value" colspan="4">{{ $orDash($student->email) }}</td>
                    </tr>
                </table>
            </td>
            <td class="layout-photo">
                <table class="photo-frame">
                    <tr>
                        <td>
                            @if ($photo)
                                <img src="{{ $photo }}" alt="Photo of {{ $student->name }}">
                            @else
                                <div class="photo-placeholder">Affix a recent<br>passport-size<br>photograph</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section-title">Parents / Guardian</div>
    <table class="form-grid">
        <tr>
            <td class="label">Father's Name</td>
            <td class="value">{{ $orDash($student->father_name) }}</td>
            <td class="gap"></td>
            <td class="label">Mother's Name</td>
            <td class="value">{{ $orDash($student->mother_name) }}</td>
        </tr>
    </table>

    <div class="section-title">Address</div>
    <table class="form-grid">
        <tr>
            <td class="label">Present Address</td>
            <td class="value">{{ $orDash($student->present_address) }}</td>
        </tr>
        <tr>
            <td class="label">Permanent Address</td>
            <td class="value">{{ $orDash($student->permanent_address) }}</td>
        </tr>
    </table>

    <div class="section-title">Emergency Contact</div>
    <table class="form-grid">
        <tr>
            <td class="label">Contact Person</td>
            <td class="value">{{ $orDash($student->emergency_contact_name) }}</td>
            <td class="gap"></td>
            <td class="label">Relation</td>
            <td class="value">{{ $orDash($student->emergency_contact_relation) }}</td>
        </tr>
        <tr>
            <td class="label">Phone</td>
            <td class="value" colspan="4">{{ $orDash($student->emergency_contact_phone) }}</td>
        </tr>
    </table>

    <div class="section-title">Course Enrollments</div>
    <table class="data">
        <thead>
            <tr>
                <th class="text-center">#</th>
                <th>Course</th>
                <th>Batch</th>
                <th>Enrollment No</th>
                <th>Date</th>
                <th class="text-right">Final Fee</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($enrollments as $enrollment)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>
                        @if ($enrollment->course)
                            <span class="bold">{{ $enrollment->course->code }}</span>
                            <div class="course-name">{{ $enrollment->course->name }}</div>
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ $enrollment->batch ? $enrollment->batch->name : '—' }}</td>
                    <td class="nowrap">{{ $enrollment->enrollment_no }}</td>
                    <td class="nowrap">{{ $formatDate($enrollment->enrollment_date) }}</td>
                    <td class="text-right nowrap">{{ \App\Support\Money::format($enrollment->final_fee, $currencyCode) }}</td>
                    <td>{{ $enrollment->status->label() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center muted">No course enrollments yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="declaration">
        <div class="declaration-title">Declaration</div>
        I, <strong>{{ $student->name }}</strong>, hereby declare that the information given in this form is true and
        complete to the best of my knowledge. I agree to abide by the rules and regulations of {{ $institute['name'] }},
        including its attendance and fee payment policies, and I understand that my admission may be cancelled if any
        information given above is found to be incorrect.
    </div>

    @include('pdf.partials.signatures', ['labels' => ["Student's Signature", "Guardian's Signature", 'Admission Officer']])
@endsection
