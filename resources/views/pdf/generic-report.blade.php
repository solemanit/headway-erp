{{--
    Generic tabular report used by App\Support\ExportResponder for every PDF export.
    Variables: $title, $columns (list of {label, align, format}), $rows (list of
    lists of already formatted strings), $filters (label => value), $summary
    (list of {label, value, emphasis?}), $recordCount.
--}}
@extends('pdf.layouts.document')

@section('title', $title)

@section('subtitle')
    {{ number_format($recordCount) }} {{ $recordCount === 1 ? 'record' : 'records' }}
@endsection

@section('content')
    @include('pdf.partials.filters', ['filters' => $filters])

    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="text-{{ $column['align'] }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $index => $column)
                        <td @class(['text-'.$column['align'], 'nowrap' => in_array($column['format'], ['money', 'number', 'date', 'datetime'], true)])>{{ $row[$index] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="text-center muted">No records found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.summary', ['items' => $summary])
@endsection
