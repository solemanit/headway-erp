{{--
    Applied filters line for reports.
    @include('pdf.partials.filters', ['filters' => ['Status' => 'Active', 'Period' => '01 Dec 2026 – 31 Dec 2026']])
--}}
@php
    $applied = array_filter($filters ?? [], fn ($value) => $value !== null && $value !== '' && $value !== []);
@endphp
@if ($applied !== [])
    <div class="filters">
        <strong>Filters:</strong>
        @foreach ($applied as $label => $value)
            {{ $label }}: {{ is_array($value) ? implode(', ', $value) : $value }}@if (! $loop->last) &nbsp;&middot;&nbsp; @endif
        @endforeach
    </div>
@endif
