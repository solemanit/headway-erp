{{--
    Right-aligned totals table.
    @include('pdf.partials.summary', ['items' => [
        ['label' => 'Subtotal', 'value' => 'BDT 1,000.00'],
        ['label' => 'Total', 'value' => 'BDT 1,150.00', 'emphasis' => true],
    ]])
--}}
@if (! empty($items))
    <table class="summary">
        @foreach ($items as $item)
            <tr @class(['emphasis' => ! empty($item['emphasis'])])>
                <td class="label">{{ $item['label'] }}</td>
                <td class="value">{{ $item['value'] }}</td>
            </tr>
        @endforeach
    </table>
@endif
