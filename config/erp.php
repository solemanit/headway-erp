<?php

/*
|--------------------------------------------------------------------------
| Headway IT ERP configuration (docs/ARCHITECTURE.md §3.9, §3.10, §6.5, §10)
|--------------------------------------------------------------------------
| This file is the single source of truth for:
|   - document numbering formats (DocumentNumberService)
|   - system account roles => chart of accounts codes (AccountResolver)
|   - upload disks/directories and export limits
|   - every system setting: group, type, default, visibility and validation
|     rules (SettingsService falls back to these defaults when a key has no
|     row in the `settings` table).
|
| Only plain values belong here (no objects or closures) so the file stays
| compatible with `php artisan config:cache`.
*/

$months = [
    ['value' => 1, 'label' => 'January'],
    ['value' => 2, 'label' => 'February'],
    ['value' => 3, 'label' => 'March'],
    ['value' => 4, 'label' => 'April'],
    ['value' => 5, 'label' => 'May'],
    ['value' => 6, 'label' => 'June'],
    ['value' => 7, 'label' => 'July'],
    ['value' => 8, 'label' => 'August'],
    ['value' => 9, 'label' => 'September'],
    ['value' => 10, 'label' => 'October'],
    ['value' => 11, 'label' => 'November'],
    ['value' => 12, 'label' => 'December'],
];

$prefixRules = ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'];

return [

    /*
    |--------------------------------------------------------------------------
    | Document numbering (§3.10)
    |--------------------------------------------------------------------------
    | format tokens: {prefix} {Y} {Ymd} {seq}
    | prefix_setting: settings key holding the prefix (takes precedence over prefix)
    | padding: zero-padding width of {seq}
    | reset: yearly (sequence key "type:Y"), daily ("type:Ymd") or never ("type")
    */
    'numbering' => [
        'student' => ['prefix_setting' => 'student_id_prefix', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'enrollment' => ['prefix_setting' => 'enrollment_prefix', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'invoice' => ['prefix_setting' => 'invoice_prefix', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 6, 'reset' => 'yearly'],
        'receipt' => ['prefix_setting' => 'receipt_prefix', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 6, 'reset' => 'yearly'],
        'transaction' => ['prefix' => 'TXN', 'format' => '{prefix}-{Ymd}-{seq}', 'padding' => 6, 'reset' => 'daily'],
        'expense' => ['prefix_setting' => 'expense_prefix', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'voucher_journal' => ['prefix' => 'JV', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'voucher_payment' => ['prefix' => 'PV', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'voucher_receipt' => ['prefix' => 'RV', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'voucher_contra' => ['prefix' => 'CV', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'voucher_adjustment' => ['prefix' => 'AV', 'format' => '{prefix}-{Y}-{seq}', 'padding' => 5, 'reset' => 'yearly'],
        'employee' => ['prefix_setting' => 'employee_prefix', 'format' => '{prefix}-{seq}', 'padding' => 4, 'reset' => 'never'],
    ],

    /*
    |--------------------------------------------------------------------------
    | System account roles => chart of accounts codes (§6.5)
    |--------------------------------------------------------------------------
    */
    'accounts' => [
        'cash' => '1110',
        'bkash' => '1121',
        'nagad' => '1122',
        'bank' => '1131',
        'card' => '1132',
        'receivable' => '1150',
        'payable' => '2110',
        'tax_payable' => '2120',
        'capital' => '3100',
        'retained_earnings' => '3200',
        'course_income' => '4100',
        'other_income' => '4200',
        'service_income' => '4300',
        'fee_adjustments' => '4900',
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads (§3.9)
    |--------------------------------------------------------------------------
    | Private files live on the "local" disk (storage/app/private) and are only
    | served through authorized endpoints; public files (logo, thumbnails) on
    | the "public" disk. Size limits come from the documents settings group.
    */
    'uploads' => [
        'private_disk' => 'local',
        'public_disk' => 'public',
        'max_files_per_request' => 10,
        'directories' => [
            'logo' => 'settings',
            'avatars' => 'avatars',
            'course_documents' => 'course-documents',
            'course_thumbnails' => 'courses/thumbnails',
            'expense_documents' => 'expense-documents',
            'student_photos' => 'student-photos',
            'employee_photos' => 'employees/photos',
        ],
        // Never stored, whatever the validation rules of the caller say.
        'blocked_extensions' => [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
            'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'asp', 'aspx', 'jsp', 'exe', 'dll', 'com',
            'bat', 'cmd', 'msi', 'vbs', 'ps1', 'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml',
            'svg', 'svgz', 'xml', 'htaccess',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Exports (ExportResponder)
    |--------------------------------------------------------------------------
    | Upper bounds that protect the server from unbounded exports; callers
    | should narrow their filters when the limit is exceeded.
    */
    'exports' => [
        'xlsx_max_rows' => 20000,
        'pdf_max_rows' => 2000,
        'pdf_landscape_columns' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings groups (display order and labels)
    |--------------------------------------------------------------------------
    */
    'setting_groups' => [
        'general' => 'General',
        'localization' => 'Localization',
        'numbering' => 'Numbering',
        'finance' => 'Finance',
        'tax' => 'Tax',
        'documents' => 'Documents',
        'notifications' => 'Notifications',
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings definitions (§10)
    |--------------------------------------------------------------------------
    | type: string | integer | decimal | boolean | json | file
    | rules: validation rules applied when the key is present in PUT /settings
    | item_rules: rules for every element of a json (array) setting
    | options: allowed values (enforced with Rule::in and exposed to the UI)
    | File settings are uploaded through dedicated endpoints and can only be
    | cleared (set to null) through PUT /settings.
    */
    'settings' => [

        // general
        'institute_name' => [
            'group' => 'general', 'label' => 'Institute Name', 'type' => 'string',
            'default' => 'Headway IT', 'is_public' => true,
            'rules' => ['required', 'string', 'max:150'],
        ],
        'institute_tagline' => [
            'group' => 'general', 'label' => 'Tagline', 'type' => 'string',
            'default' => 'Professional IT Training Institute', 'is_public' => true,
            'rules' => ['nullable', 'string', 'max:255'],
        ],
        'address' => [
            'group' => 'general', 'label' => 'Address', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'max:500'],
        ],
        'phone' => [
            'group' => 'general', 'label' => 'Phone', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,20}$/'],
        ],
        'email' => [
            'group' => 'general', 'label' => 'Email', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'email', 'max:255'],
        ],
        'website' => [
            'group' => 'general', 'label' => 'Website', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'url:http,https', 'max:255'],
        ],
        'logo_path' => [
            'group' => 'general', 'label' => 'Logo', 'type' => 'file',
            'default' => null, 'is_public' => true, 'disk' => 'public',
            'rules' => ['nullable'],
        ],

        // localization
        'currency_code' => [
            'group' => 'localization', 'label' => 'Currency Code', 'type' => 'string',
            'default' => 'BDT', 'is_public' => true,
            'rules' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ],
        'currency_symbol' => [
            'group' => 'localization', 'label' => 'Currency Symbol', 'type' => 'string',
            'default' => '৳', 'is_public' => true,
            'rules' => ['required', 'string', 'max:10'],
        ],
        'timezone' => [
            'group' => 'localization', 'label' => 'Timezone', 'type' => 'string',
            'default' => 'Asia/Dhaka', 'is_public' => false,
            'rules' => ['required', 'string', 'timezone:all'],
        ],
        'date_format' => [
            'group' => 'localization', 'label' => 'Date Format', 'type' => 'string',
            'default' => 'd M Y', 'is_public' => true,
            'rules' => ['required', 'string'],
            'options' => [
                ['value' => 'd M Y', 'label' => '01 Dec 2026'],
                ['value' => 'd F Y', 'label' => '01 December 2026'],
                ['value' => 'd/m/Y', 'label' => '01/12/2026'],
                ['value' => 'd-m-Y', 'label' => '01-12-2026'],
                ['value' => 'd.m.Y', 'label' => '01.12.2026'],
                ['value' => 'm/d/Y', 'label' => '12/01/2026'],
                ['value' => 'Y-m-d', 'label' => '2026-12-01'],
            ],
        ],

        // numbering
        'student_id_prefix' => [
            'group' => 'numbering', 'label' => 'Student ID Prefix', 'type' => 'string',
            'default' => 'HIT', 'is_public' => false, 'rules' => $prefixRules,
        ],
        'invoice_prefix' => [
            'group' => 'numbering', 'label' => 'Invoice Prefix', 'type' => 'string',
            'default' => 'INV', 'is_public' => false, 'rules' => $prefixRules,
        ],
        'receipt_prefix' => [
            'group' => 'numbering', 'label' => 'Receipt Prefix', 'type' => 'string',
            'default' => 'RCT', 'is_public' => false, 'rules' => $prefixRules,
        ],
        'enrollment_prefix' => [
            'group' => 'numbering', 'label' => 'Enrollment Prefix', 'type' => 'string',
            'default' => 'ENR', 'is_public' => false, 'rules' => $prefixRules,
        ],
        'expense_prefix' => [
            'group' => 'numbering', 'label' => 'Expense Prefix', 'type' => 'string',
            'default' => 'EXP', 'is_public' => false, 'rules' => $prefixRules,
        ],
        'employee_prefix' => [
            'group' => 'numbering', 'label' => 'Employee ID Prefix', 'type' => 'string',
            'default' => 'EMP', 'is_public' => false, 'rules' => $prefixRules,
        ],

        // finance
        'financial_year_start_month' => [
            'group' => 'finance', 'label' => 'Financial Year Start Month', 'type' => 'integer',
            'default' => 7, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:1,12'],
            'options' => $months,
        ],
        'max_discount_without_approval_percent' => [
            'group' => 'finance', 'label' => 'Max Discount Without Approval (%)', 'type' => 'decimal',
            'default' => '20.00', 'is_public' => false,
            'rules' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ],
        'invoice_due_days' => [
            'group' => 'finance', 'label' => 'Invoice Due Days', 'type' => 'integer',
            'default' => 7, 'is_public' => false,
            'rules' => ['required', 'integer', 'min:0', 'max:365'],
        ],
        'default_installment_count' => [
            'group' => 'finance', 'label' => 'Default Installment Count', 'type' => 'integer',
            'default' => 3, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:2,24'],
        ],
        'payment_method_accounts' => [
            'group' => 'finance', 'label' => 'Payment Method Accounts', 'type' => 'json',
            'default' => [
                'cash' => '1110',
                'bkash' => '1121',
                'nagad' => '1122',
                'bank_transfer' => '1131',
                'card' => '1132',
                'other' => '1110',
            ],
            'is_public' => false,
            'rules' => [
                'required', 'array:cash,bkash,nagad,bank_transfer,card,other',
                'required_array_keys:cash,bkash,nagad,bank_transfer,card,other',
            ],
            'item_rules' => ['required', 'string', 'max:20', 'exists:accounts,code,is_group,0,is_active,1'],
        ],
        'invoice_terms' => [
            'group' => 'finance', 'label' => 'Invoice Terms', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'max:2000'],
        ],
        'receipt_note' => [
            'group' => 'finance', 'label' => 'Receipt Note', 'type' => 'string',
            'default' => null, 'is_public' => false,
            'rules' => ['nullable', 'string', 'max:1000'],
        ],

        // tax
        'tax_enabled' => [
            'group' => 'tax', 'label' => 'Enable Tax', 'type' => 'boolean',
            'default' => false, 'is_public' => false,
            'rules' => ['required', 'boolean'],
        ],
        'tax_label' => [
            'group' => 'tax', 'label' => 'Tax Label', 'type' => 'string',
            'default' => 'VAT', 'is_public' => false,
            'rules' => ['required', 'string', 'max:30'],
        ],
        'tax_rate' => [
            'group' => 'tax', 'label' => 'Tax Rate (%)', 'type' => 'decimal',
            'default' => '0.00', 'is_public' => false,
            'rules' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ],
        'tax_registration_no' => [
            'group' => 'tax', 'label' => 'Tax Registration No.', 'type' => 'string',
            'default' => '', 'is_public' => false,
            'rules' => ['nullable', 'string', 'max:50'],
        ],

        // documents
        'document_max_size_mb' => [
            'group' => 'documents', 'label' => 'Max Document Size (MB)', 'type' => 'integer',
            'default' => 20, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:1,100'],
        ],
        'allowed_document_types' => [
            'group' => 'documents', 'label' => 'Allowed Document Types', 'type' => 'json',
            'default' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip'],
            'is_public' => false,
            'rules' => ['required', 'array', 'list', 'min:1'],
            'item_rules' => ['required', 'string', 'distinct', 'in:pdf,doc,docx,ppt,pptx,xls,xlsx,zip'],
        ],
        'image_max_size_mb' => [
            'group' => 'documents', 'label' => 'Max Image Size (MB)', 'type' => 'integer',
            'default' => 2, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:1,20'],
        ],

        // notifications
        'reminder_days_before' => [
            'group' => 'notifications', 'label' => 'Reminder Days Before Due Date', 'type' => 'integer',
            'default' => 3, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:0,30'],
        ],
        'overdue_reminder_interval_days' => [
            'group' => 'notifications', 'label' => 'Overdue Reminder Interval (days)', 'type' => 'integer',
            'default' => 7, 'is_public' => false,
            'rules' => ['required', 'integer', 'between:1,90'],
        ],
        'send_student_emails' => [
            'group' => 'notifications', 'label' => 'Send Student Emails', 'type' => 'boolean',
            'default' => true, 'is_public' => false,
            'rules' => ['required', 'boolean'],
        ],
    ],

];
