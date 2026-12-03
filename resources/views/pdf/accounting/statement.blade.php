{{--
    Financial statement (App\Services\Accounting\AccountingExporter::statement).
    Variables: $title, $subtitle, $filters (label => value), $columns (list of
    {key, label, format, align}), $blocks (list of {heading, rows: list of
    {cells: key => formatted string, style: normal|muted|section|subtotal|total}}),
    $summary (list of {label, value, emphasis}), $notes (list of strings).
--}}
@extends('pdf.layouts.document')

@section('title', $title)

@section('subtitle', $subtitle)

@push('styles')
    <style>
        .block-heading {
            margin: 10pt 0 3pt 0;
            font-size: 9pt;
            font-weight: bold;
            color: #101828;
        }

        table.statement {
            margin-bottom: 4pt;
        }

        table.statement tr.row-muted td {
            color: #667085;
            font-style: italic;
        }

        table.statement tr.row-section td {
            padding-top: 6pt;
            font-weight: bold;
            color: #344054;
            background-color: #ffffff;
        }

        table.statement tr.row-subtotal td {
            font-weight: bold;
            border-top: 0.75pt solid #d0d5dd;
            background-color: #f9fafb;
        }

        table.statement tr.row-total td {
            font-weight: bold;
            border-top: 1pt solid #344054;
            border-bottom: 1.5pt double #344054;
            background-color: #f2f4f7;
            color: #101828;
        }
    </style>
@endpush

@section('content')
    @include('pdf.partials.filters', ['filters' => $filters])

    @foreach ($blocks as $block)
        @if ($block['heading'] !== null)
            <div class="block-heading">{{ $block['heading'] }}</div>
        @endif

        <table class="data statement">
            @if ($block['heading'] !== null || $loop->first)
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th class="text-{{ $column['align'] }}">{{ $column['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody>
                @foreach ($block['rows'] as $row)
                    <tr class="row-{{ $row['style'] }}">
                        @foreach ($columns as $column)
                            <td @class(['text-'.$column['align'], 'nowrap' => in_array($column['format'], ['money', 'number', 'date'], true)])>{{ $row['cells'][$column['key']] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    @include('pdf.partials.summary', ['items' => $summary])

    @foreach ($notes as $note)
        <div class="note">{{ $note }}</div>
    @endforeach
@endsection
