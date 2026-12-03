{{--
    Shared print layout for every PDF (invoices, receipts, vouchers, reports).

    Usage:
        @extends('pdf.layouts.document')
        @section('title', 'Money Receipt')            document title (required)
        @section('subtitle', 'Original copy')          optional line under the title
        @section('meta') ...right-aligned details... @endsection   optional
        @section('content') ... @endsection
        @push('styles') <style>...</style> @endpush    optional extra CSS

    Shared variables (App\Providers\ErpServiceProvider view composer):
        $institute (name, tagline, address, phone, email, website, logo_file),
        $currencyCode, $dateFormat, $generatedAt, $generatedBy.
    Print amounts with App\Support\Money::format($amount, $currencyCode) → "BDT 1,250.00"
    (DejaVu Sans has no Taka glyph). Page numbers are stamped by PdfService.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title', $institute['name'])</title>
    @include('pdf.partials.styles')
    @stack('styles')
</head>
<body>
    @include('pdf.partials.footer')

    @include('pdf.partials.header')

    <table class="title-block">
        <tr>
            <td class="title-cell">
                <div class="doc-title">@yield('title')</div>
                @hasSection('subtitle')
                    <div class="doc-subtitle">@yield('subtitle')</div>
                @endif
            </td>
            @hasSection('meta')
                <td class="doc-meta">@yield('meta')</td>
            @endif
        </tr>
    </table>

    <main>
        @yield('content')
    </main>
</body>
</html>
