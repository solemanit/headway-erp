{{--
    Label / value grid for document headers (student, invoice, voucher details).
    @include('pdf.partials.details', ['items' => ['Student' => $name, 'Invoice No' => $no], 'columns' => 2])
    Null or empty values are skipped.
--}}
@php
    $columns = max(1, (int) ($columns ?? 2));
    $pairs = array_filter(
        $items ?? [],
        fn ($value) => $value !== null && $value !== '',
    );
    $rows = array_chunk($pairs, $columns, true);
@endphp
@if ($pairs !== [])
    <table class="details">
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $label => $value)
                    <td class="label">{{ $label }}</td>
                    <td class="value">{{ $value }}</td>
                @endforeach
                @for ($i = count($row); $i < $columns; $i++)
                    <td class="label"></td>
                    <td class="value"></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif
