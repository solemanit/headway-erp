{{--
    Signature lines at the end of a document.
    @include('pdf.partials.signatures', ['labels' => ['Received By', 'Authorized Signature']])
--}}
@php
    $labels = $labels ?? ['Prepared By', 'Authorized Signature'];
@endphp
<table class="signatures">
    <tr>
        @foreach ($labels as $label)
            <td style="width: {{ round(100 / max(1, count($labels)), 2) }}%">
                <div class="signature-line">{{ $label }}</div>
            </td>
        @endforeach
    </tr>
</table>
