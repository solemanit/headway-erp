{{-- Institute letterhead (settings → general). Expects $institute from the pdf.* view composer. --}}
@php
    $contactLines = array_values(array_filter([
        $institute['address'] ?? null,
        implode('  |  ', array_filter([
            ! empty($institute['phone']) ? 'Phone: '.$institute['phone'] : null,
            ! empty($institute['email']) ? 'Email: '.$institute['email'] : null,
        ])),
        $institute['website'] ?? null,
    ]));
@endphp
<table class="letterhead">
    <tr>
        @if (! empty($institute['logo_file']))
            <td class="letterhead-logo">
                <img src="{{ $institute['logo_file'] }}" alt="{{ $institute['name'] }}">
            </td>
        @endif
        <td>
            <div class="institute-name">{{ $institute['name'] }}</div>
            @if (! empty($institute['tagline']))
                <div class="institute-tagline">{{ $institute['tagline'] }}</div>
            @endif
        </td>
        @if ($contactLines !== [])
            <td class="letterhead-contact">
                @foreach ($contactLines as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </td>
        @endif
    </tr>
</table>
<div class="letterhead-rule"></div>
