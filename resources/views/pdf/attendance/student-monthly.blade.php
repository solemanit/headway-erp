{{--
    Monthly student attendance register of one batch (landscape).
    Variables: $title, $register (StudentAttendanceService::monthly()), $statusCodes (status => letter).
--}}
@extends('pdf.layouts.document')

@php
    $batch = $register['batch'];
    $weekdayLabels = ['sat' => 'Sa', 'sun' => 'Su', 'mon' => 'Mo', 'tue' => 'Tu', 'wed' => 'We', 'thu' => 'Th', 'fri' => 'Fr'];
    $percent = fn ($value) => $value === null ? '—' : number_format((float) $value, 2).'%';
@endphp

@push('styles')
    @include('pdf.attendance.partials.register-styles')
@endpush

@section('title', $title)

@section('subtitle')
    {{ $batch['code'] }} · {{ $batch['name'] }} — {{ $register['month_label'] }}
@endsection

@section('meta')
    @if ($batch['course'])
        <div><strong>Course:</strong> {{ $batch['course']['code'] }} · {{ $batch['course']['name'] }}</div>
    @endif
    <div><strong>Instructor:</strong> {{ $batch['instructor']['name'] ?? 'Not assigned' }}</div>
    @if ($batch['class_days'] !== [])
        <div>
            <strong>Schedule:</strong>
            {{ implode(', ', array_map(fn ($day) => ucfirst($day), $batch['class_days'])) }}
            @if ($batch['start_time'] && $batch['end_time'])
                · {{ $batch['start_time'] }}–{{ $batch['end_time'] }}
            @endif
        </div>
    @endif
    @if ($batch['room'])
        <div><strong>Room:</strong> {{ $batch['room'] }}</div>
    @endif
@endsection

@section('content')
    <div class="legend">
        @foreach ($statusCodes as $status => $code)
            <strong>{{ $code }}</strong> {{ \Illuminate\Support\Str::headline($status) }}@if (! $loop->last) &nbsp;·&nbsp; @endif
        @endforeach
        &nbsp;&nbsp;<span class="swatch"></span> Scheduled class day
        &nbsp;·&nbsp; Class days this month: {{ $register['class_days_count'] }}
        &nbsp;·&nbsp; Days marked: {{ $register['marked_days_count'] }}
    </div>

    <table class="register">
        <thead>
            <tr>
                <th class="serial">#</th>
                <th class="name">Student</th>
                @foreach ($register['days'] as $day)
                    <th @class(['class-day' => $day['is_class_day'] === true])>
                        {{ $day['day'] }}
                        <span class="weekday">{{ $weekdayLabels[$day['weekday']] }}</span>
                    </th>
                @endforeach
                <th class="total">P</th>
                <th class="total">A</th>
                <th class="total">L</th>
                <th class="total">E</th>
                <th class="percent">%</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($register['students'] as $index => $row)
                @php $statuses = (array) $row['statuses']; @endphp
                <tr @class(['inactive' => ! $row['in_batch']])>
                    <td class="serial">{{ $index + 1 }}</td>
                    <td class="name">
                        {{ $row['student']['name'] ?? '—' }}
                        <span class="code">
                            {{ $row['student']['student_code'] ?? '' }}
                            @unless ($row['in_batch'])
                                · {{ $row['enrollment_status_label'] }}
                            @endunless
                        </span>
                    </td>
                    @foreach ($register['days'] as $day)
                        @php $status = $statuses[$day['date']] ?? null; @endphp
                        <td @class(['class-day' => $day['is_class_day'] === true, 'status-'.$status => $status !== null])>
                            {{ $status !== null ? $statusCodes[$status] : '' }}
                        </td>
                    @endforeach
                    <td class="total">{{ $row['totals']['present'] }}</td>
                    <td class="total">{{ $row['totals']['absent'] }}</td>
                    <td class="total">{{ $row['totals']['late'] }}</td>
                    <td class="total">{{ $row['totals']['excused'] }}</td>
                    <td class="percent">{{ $percent($row['totals']['percentage']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($register['days']) + 7 }}" class="muted">No students in this batch for the selected month.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.summary', ['items' => [
        ['label' => 'Present', 'value' => number_format($register['totals']['present'])],
        ['label' => 'Absent', 'value' => number_format($register['totals']['absent'])],
        ['label' => 'Late', 'value' => number_format($register['totals']['late'])],
        ['label' => 'Excused', 'value' => number_format($register['totals']['excused'])],
        ['label' => 'Overall attendance (present + late over marked)', 'value' => $percent($register['totals']['percentage']), 'emphasis' => true],
    ]])

    @include('pdf.partials.signatures', ['labels' => ['Instructor', 'Course Coordinator']])
@endsection
