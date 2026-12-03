{{-- Fixed footer repeated on every page; "Page X of Y" is drawn on the right by PdfService. --}}
<div class="page-footer">
    Generated on {{ $generatedAt }} by {{ $generatedBy }}
    @if (! empty($institute['name']))
        &nbsp;&middot;&nbsp; {{ $institute['name'] }}
    @endif
</div>
