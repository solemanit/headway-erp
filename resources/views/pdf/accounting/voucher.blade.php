{{--
    Journal voucher (App\Services\Accounting\AccountingExporter::voucher).
    Variables: $title, $entry (JournalEntry), $voucherDate, $statusLabel,
    $watermark (DRAFT|REVERSED|null), $details (label => value), $lines (list of
    {line_no, code, account, description, student, debit, credit}), $totalDebit,
    $totalCredit, $amountInWords, $signatures (list of {label, name}).
--}}
@extends('pdf.layouts.document')

@section('title', $title)

@section('subtitle', $entry->narration ?? '')

@section('meta')
    <div><strong>Voucher No:</strong> {{ $entry->voucher_no }}</div>
    <div><strong>Date:</strong> {{ $voucherDate }}</div>
    <div><strong>Status:</strong> {{ $statusLabel }}</div>
@endsection

@push('styles')
    <style>
        .watermark {
            position: fixed;
            top: 300pt;
            left: 60pt;
            width: 420pt;
            text-align: center;
            font-size: 64pt;
            font-weight: bold;
            letter-spacing: 6pt;
            color: #f2f4f7;
            transform: rotate(-28deg);
            z-index: -1;
        }

        .amount-words {
            margin: 2pt 0 8pt 0;
            padding: 6pt 8pt;
            border: 0.5pt solid #d0d5dd;
            background-color: #f9fafb;
            font-size: 8.5pt;
        }

        .amount-words .label {
            color: #667085;
            font-size: 7.5pt;
        }

        .signature-name {
            min-height: 12pt;
            margin-bottom: 3pt;
            font-size: 8pt;
            font-weight: bold;
            color: #101828;
        }

        .line-student {
            color: #667085;
            font-size: 7pt;
        }
    </style>
@endpush

@section('content')
    @if ($watermark !== null)
        <div class="watermark">{{ $watermark }}</div>
    @endif

    @include('pdf.partials.details', ['items' => $details, 'columns' => 2])

    <table class="data">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%">#</th>
                <th style="width: 10%">Code</th>
                <th style="width: 26%">Account</th>
                <th>Particulars</th>
                <th class="text-right" style="width: 14%">Debit ({{ $currencyCode }})</th>
                <th class="text-right" style="width: 14%">Credit ({{ $currencyCode }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td class="text-center">{{ $line['line_no'] }}</td>
                    <td class="nowrap">{{ $line['code'] }}</td>
                    <td>{{ $line['account'] }}</td>
                    <td>
                        {{ $line['description'] }}
                        @if ($line['student'] !== null)
                            <div class="line-student">Student: {{ $line['student'] }}</div>
                        @endif
                    </td>
                    <td class="text-right nowrap">{{ $line['debit'] }}</td>
                    <td class="text-right nowrap">{{ $line['credit'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="text-right">Total</td>
                <td class="text-right nowrap">{{ $totalDebit }}</td>
                <td class="text-right nowrap">{{ $totalCredit }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="amount-words">
        <div class="label">Amount in words</div>
        <div class="bold">{{ $amountInWords }}</div>
    </div>

    <table class="signatures">
        <tr>
            @foreach ($signatures as $signature)
                <td style="width: {{ round(100 / max(1, count($signatures)), 2) }}%">
                    <div class="signature-name">{{ $signature['name'] ?? '' }}</div>
                    <div class="signature-line">{{ $signature['label'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>
@endsection
