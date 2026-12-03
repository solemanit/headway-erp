<style>
    @page {
        margin: 28pt 28pt 50pt 28pt;
    }

    body {
        margin: 0;
        font-family: 'DejaVu Sans', sans-serif;
        font-size: 8.5pt;
        line-height: 1.4;
        color: #1d2939;
    }

    table {
        border-collapse: collapse;
    }

    thead {
        display: table-header-group;
    }

    tr {
        page-break-inside: avoid;
    }

    /* Footer (fixed: repeated on every page; page numbers are drawn by PdfService) */
    .page-footer {
        position: fixed;
        left: 0;
        right: 0;
        bottom: -36pt;
        height: 18pt;
        padding-top: 5pt;
        border-top: 0.5pt solid #d0d5dd;
        font-size: 7.5pt;
        color: #667085;
    }

    /* Letterhead */
    .letterhead {
        width: 100%;
        margin-bottom: 6pt;
    }

    .letterhead td {
        vertical-align: middle;
    }

    .letterhead-logo {
        width: 62pt;
        padding-right: 10pt;
    }

    .letterhead-logo img {
        max-width: 62pt;
        max-height: 52pt;
    }

    .institute-name {
        font-size: 16pt;
        font-weight: bold;
        color: #101828;
    }

    .institute-tagline {
        margin-top: 1pt;
        font-size: 8.5pt;
        color: #465fff;
    }

    .letterhead-contact {
        width: 42%;
        text-align: right;
        font-size: 7.5pt;
        line-height: 1.5;
        color: #475467;
    }

    .letterhead-rule {
        height: 0;
        margin: 0 0 12pt 0;
        border: 0;
        border-top: 2pt solid #465fff;
    }

    /* Title block */
    .title-block {
        width: 100%;
        margin-bottom: 12pt;
    }

    .title-cell {
        vertical-align: top;
    }

    .doc-title {
        font-size: 14pt;
        font-weight: bold;
        letter-spacing: 0.8pt;
        text-transform: uppercase;
        color: #101828;
    }

    .doc-subtitle {
        margin-top: 2pt;
        font-size: 8.5pt;
        color: #667085;
    }

    .doc-meta {
        vertical-align: top;
        text-align: right;
        font-size: 8.5pt;
        line-height: 1.6;
    }

    /* Data tables */
    table.data {
        width: 100%;
        margin-bottom: 10pt;
    }

    table.data th {
        padding: 5pt 6pt;
        background-color: #f2f4f7;
        border-bottom: 1pt solid #d0d5dd;
        font-size: 7.5pt;
        font-weight: bold;
        text-align: left;
        text-transform: uppercase;
        color: #344054;
    }

    table.data td {
        padding: 4pt 6pt;
        border-bottom: 0.5pt solid #eaecf0;
        font-size: 8pt;
        vertical-align: top;
    }

    table.data tbody tr:nth-child(even) td {
        background-color: #fcfcfd;
    }

    table.data tfoot td {
        border-top: 1pt solid #d0d5dd;
        border-bottom: 0;
        font-weight: bold;
    }

    /* Key / value details */
    table.details {
        width: 100%;
        margin-bottom: 12pt;
    }

    table.details td {
        padding: 3pt 6pt 3pt 0;
        vertical-align: top;
    }

    table.details .label {
        width: 18%;
        font-size: 7.5pt;
        color: #667085;
    }

    table.details .value {
        font-weight: bold;
    }

    /* Totals / summary */
    table.summary {
        width: 46%;
        margin: 4pt 0 12pt auto;
    }

    table.summary td {
        padding: 3pt 6pt;
        border-bottom: 0.5pt solid #eaecf0;
    }

    table.summary .label {
        color: #475467;
    }

    table.summary .value {
        text-align: right;
        white-space: nowrap;
        font-weight: bold;
    }

    table.summary tr.emphasis td {
        padding: 5pt 6pt;
        background-color: #f2f4f7;
        border-bottom: 1.5pt solid #101828;
        font-size: 10pt;
        font-weight: bold;
        color: #101828;
    }

    .filters {
        margin-bottom: 8pt;
        padding: 5pt 7pt;
        background-color: #f9fafb;
        border: 0.5pt solid #eaecf0;
        font-size: 7.5pt;
        color: #475467;
    }

    .filters strong {
        color: #344054;
    }

    /* Signatures */
    table.signatures {
        width: 100%;
        margin-top: 42pt;
    }

    table.signatures td {
        padding: 0 14pt;
        text-align: center;
        vertical-align: bottom;
    }

    .signature-line {
        padding-top: 4pt;
        border-top: 0.75pt solid #344054;
        font-size: 7.5pt;
        color: #344054;
    }

    .note {
        margin-top: 10pt;
        font-size: 7.5pt;
        color: #475467;
    }

    /* Utilities */
    .text-left,
    table.data th.text-left { text-align: left; }
    .text-right,
    table.data th.text-right { text-align: right; }
    .text-center,
    table.data th.text-center { text-align: center; }
    .nowrap { white-space: nowrap; }
    .muted { color: #667085; }
    .bold { font-weight: bold; }
    .small { font-size: 7pt; }
    .page-break { page-break-after: always; }
</style>
