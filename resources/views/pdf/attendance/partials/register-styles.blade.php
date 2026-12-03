{{-- Compact grid styles shared by the monthly attendance registers (landscape A4). --}}
<style>
    table.register {
        width: 100%;
        margin-bottom: 8pt;
        table-layout: fixed;
    }

    table.register th,
    table.register td {
        padding: 2pt 1pt;
        border: 0.5pt solid #d0d5dd;
        font-size: 6.5pt;
        text-align: center;
        vertical-align: middle;
        overflow: hidden;
    }

    table.register th {
        background-color: #f2f4f7;
        font-weight: bold;
        color: #344054;
    }

    table.register th.name,
    table.register td.name {
        width: 118pt;
        padding-left: 3pt;
        text-align: left;
    }

    table.register th.serial,
    table.register td.serial {
        width: 12pt;
    }

    table.register th.total,
    table.register td.total {
        width: 17pt;
        font-weight: bold;
    }

    table.register th.percent,
    table.register td.percent {
        width: 24pt;
        font-weight: bold;
    }

    table.register .weekday {
        display: block;
        font-size: 5pt;
        font-weight: normal;
        color: #667085;
    }

    table.register .class-day {
        background-color: #eef4ff;
    }

    table.register .weekend {
        background-color: #f9fafb;
    }

    table.register .code {
        display: block;
        font-size: 5.5pt;
        color: #667085;
    }

    table.register .status-absent {
        color: #b42318;
        font-weight: bold;
    }

    table.register .status-late,
    table.register .status-half_day {
        color: #b54708;
        font-weight: bold;
    }

    table.register .status-excused,
    table.register .status-leave,
    table.register .status-holiday {
        color: #175cd3;
    }

    table.register tr.inactive td.name {
        color: #98a2b3;
    }

    .legend {
        margin-bottom: 6pt;
        font-size: 7pt;
        color: #475467;
    }

    .legend .swatch {
        display: inline-block;
        width: 8pt;
        height: 7pt;
        border: 0.5pt solid #d0d5dd;
        background-color: #eef4ff;
        vertical-align: middle;
    }
</style>
