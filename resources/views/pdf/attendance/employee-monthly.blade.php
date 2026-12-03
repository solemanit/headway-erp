{{--
    Monthly staff attendance register (landscape).
    Variables: $title, $register (EmployeeAttendanceService::monthly()), $filters (label => value),
    $statusCodes (status => code).
--}}
@extends('pdf.layouts.document')

@php
    $weekdayLabels = ['sat' => 'Sa', 'sun' => 'Su', 'mon' => 'Mo', 'tue' => 'Tu', 'wed' => 'We', 'thu' => 'Th', 'fri' => 'Fr'];
    $statusColumns = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'half_day' => 'H', 'leave' => 'LV', 'holiday' => 'HD'];
@endphp

@push('styles')
    @include('pdf.attendance.partials.register-styles')
@endpush

@section('title', $title)

@section('subtitle')
    {{ $register['month_label'] }} · {{ number_format(count($register['employees'])) }} {{ count($register['employees']) === 1 ? 'employee' : 'employees' }}
@endsection

@section('content')
    @include('pdf.partials.filters', ['filters' => $filters])

    <div class="legend">
        @foreach ($statusCodes as $status => $code)
            <strong>{{ $code }}</strong> {{ \Illuminate\Support\Str::headline($status) }}@if (! $loop->last) &nbsp;·&nbsp; @endif
        @endforeach
    </div>

    <table class="register">
        <thead>
            <tr>
                <th class="serial">#</th>
                <th class="name">Employee</th>
                @foreach ($register['days'] as $day)
                    <th @class(['weekend' => $day['weekday'] === 'fri'])>
                        {{ $day['day'] }}
                        <span class="weekday">{{ $weekdayLabels[$day['weekday']] }}</span>
                    </th>
                @endforeach
                @foreach ($statusColumns as $code)
                    <th class="total">{{ $code }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($register['employees'] as $index => $row)
                @php $statuses = (array) $row['statuses']; @endphp
                <tr @class(['inactive' => $row['employee']['employment_status'] !== 'active'])>
                    <td class="serial">{{ $index + 1 }}</td>
                    <td class="name">
                        {{ $row['employee']['name'] }}
                        <span class="code">
                            {{ $row['employee']['employee_code'] }}
                            @if ($row['employee']['designation'])
                                · {{ $row['employee']['designation']['name'] }}
                            @endif
                        </span>
                    </td>
                    @foreach ($register['days'] as $day)
                        @php $status = $statuses[$day['date']] ?? null; @endphp
                        <td @class(['weekend' => $day['weekday'] === 'fri', 'status-'.$status => $status !== null])>
                            {{ $status !== null ? $statusCodes[$status] : '' }}
                        </td>
                    @endforeach
                    @foreach (array_keys($statusColumns) as $status)
                        <td class="total">{{ $row['totals'][$status] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($register['days']) + 2 + count($statusColumns) }}" class="muted">No employees match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.summary', ['items' => [
        ['label' => 'Present', 'value' => number_format($register['totals']['present'])],
        ['label' => 'Late', 'value' => number_format($register['totals']['late'])],
        ['label' => 'Half day', 'value' => number_format($register['totals']['half_day'])],
        ['label' => 'Absent', 'value' => number_format($register['totals']['absent'])],
        ['label' => 'Leave', 'value' => number_format($register['totals']['leave'])],
        ['label' => 'Holiday', 'value' => number_format($register['totals']['holiday'])],
        ['label' => 'Marked days', 'value' => number_format($register['totals']['marked']), 'emphasis' => true],
    ]])
@endsection
