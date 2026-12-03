<?php

/*
|--------------------------------------------------------------------------
| Permission matrix (docs/ARCHITECTURE.md §5)
|--------------------------------------------------------------------------
| Permission names are "{module}.{action}". Every module receives every action
| so administrators can configure roles freely from the permission matrix UI.
| Role definitions: module => list of actions, or '*' for all actions.
| A role defined as ['*'] receives every permission.
*/

$all = ['view', 'create', 'edit', 'delete', 'approve', 'print', 'export', 'manage'];
$operate = ['view', 'create', 'edit', 'approve', 'print', 'export'];
$review = ['view', 'print', 'export'];

return [

    'guard' => 'web',

    'super_admin_role' => 'Super Admin',

    'actions' => [
        'view' => 'View',
        'create' => 'Create',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'approve' => 'Approve',
        'print' => 'Print',
        'export' => 'Export',
        'manage' => 'Manage',
    ],

    /* Module key => [label, group] — groups drive the permission matrix UI. */
    'modules' => [
        'dashboard' => ['label' => 'Dashboard', 'group' => 'System'],
        'users' => ['label' => 'Users', 'group' => 'System'],
        'roles' => ['label' => 'Roles & Permissions', 'group' => 'System'],
        'audit_logs' => ['label' => 'Audit Logs', 'group' => 'System'],
        'settings' => ['label' => 'System Settings', 'group' => 'System'],
        'notifications' => ['label' => 'Notifications', 'group' => 'System'],

        'course_categories' => ['label' => 'Course Categories', 'group' => 'Academic'],
        'courses' => ['label' => 'Courses', 'group' => 'Academic'],
        'course_documents' => ['label' => 'Course Documents', 'group' => 'Academic'],
        'promotions' => ['label' => 'Promotions', 'group' => 'Academic'],
        'batches' => ['label' => 'Batches', 'group' => 'Academic'],

        'students' => ['label' => 'Students', 'group' => 'Students'],
        'enrollments' => ['label' => 'Enrollments', 'group' => 'Students'],

        'invoices' => ['label' => 'Invoices', 'group' => 'Finance'],
        'installments' => ['label' => 'Installments', 'group' => 'Finance'],
        'payments' => ['label' => 'Payments', 'group' => 'Finance'],
        'expense_categories' => ['label' => 'Expense Categories', 'group' => 'Finance'],
        'expenses' => ['label' => 'Expenses', 'group' => 'Finance'],

        'accounts' => ['label' => 'Chart of Accounts', 'group' => 'Accounting'],
        'journal_entries' => ['label' => 'Journal Vouchers', 'group' => 'Accounting'],
        'accounting_periods' => ['label' => 'Accounting Periods', 'group' => 'Accounting'],
        'financial_reports' => ['label' => 'Financial Statements', 'group' => 'Accounting'],
        'reports' => ['label' => 'Reports & Analytics', 'group' => 'Reports'],

        'departments' => ['label' => 'Departments', 'group' => 'HR & Attendance'],
        'designations' => ['label' => 'Designations', 'group' => 'HR & Attendance'],
        'employees' => ['label' => 'Employees', 'group' => 'HR & Attendance'],
        'attendance' => ['label' => 'Attendance', 'group' => 'HR & Attendance'],
    ],

    'roles' => [
        'Super Admin' => ['*'],

        'Administrator' => ['*'],

        'Manager' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'courses' => $operate,
            'course_categories' => $operate,
            'course_documents' => $operate,
            'promotions' => $operate,
            'batches' => $operate,
            'students' => $operate,
            'enrollments' => $operate,
            'employees' => $operate,
            'departments' => $operate,
            'designations' => $operate,
            'attendance' => $operate,
            'invoices' => ['view', 'print', 'export', 'approve'],
            'installments' => ['view', 'print', 'export', 'approve'],
            'payments' => ['view', 'print', 'export', 'approve'],
            'expenses' => ['view', 'print', 'export', 'approve'],
            'expense_categories' => ['view'],
            'accounts' => $review,
            'journal_entries' => $review,
            'financial_reports' => $review,
            'reports' => $review,
            'accounting_periods' => ['view'],
            'users' => ['view'],
            'audit_logs' => ['view'],
        ],

        'Accountant' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'invoices' => ['view', 'create', 'edit', 'print', 'export'],
            'installments' => ['view', 'create', 'edit', 'print', 'export'],
            'payments' => ['view', 'create', 'print', 'export'],
            'expenses' => ['view', 'create', 'edit', 'print', 'export'],
            'expense_categories' => ['view', 'create', 'edit'],
            'accounts' => ['view', 'create', 'edit', 'print', 'export'],
            'journal_entries' => ['view', 'create', 'edit', 'approve', 'print', 'export'],
            'accounting_periods' => ['view', 'manage'],
            'financial_reports' => $review,
            'reports' => $review,
            'students' => ['view'],
            'enrollments' => ['view'],
            'courses' => ['view'],
            'employees' => ['view'],
        ],

        'Course Coordinator' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'courses' => ['view', 'create', 'edit', 'print', 'export'],
            'course_categories' => ['view', 'create', 'edit'],
            'course_documents' => ['view', 'create', 'edit', 'delete'],
            'promotions' => ['view'],
            'batches' => ['view', 'create', 'edit', 'print', 'export'],
            'attendance' => ['view', 'create', 'edit', 'print', 'export'],
            'students' => ['view', 'print'],
            'enrollments' => ['view', 'print'],
            'employees' => ['view'],
            'reports' => $review,
        ],

        'Instructor' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'courses' => ['view'],
            'course_documents' => ['view', 'create', 'edit'],
            'batches' => ['view'],
            'students' => ['view'],
            'enrollments' => ['view'],
            'attendance' => ['view', 'create', 'edit', 'print'],
        ],

        'Admission Officer' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'students' => ['view', 'create', 'edit', 'print', 'export'],
            'enrollments' => ['view', 'create', 'edit', 'print', 'export'],
            'invoices' => ['view', 'print'],
            'installments' => ['view', 'create', 'print'],
            'payments' => ['view', 'create', 'print'],
            'courses' => ['view'],
            'batches' => ['view'],
            'promotions' => ['view'],
            'reports' => ['view'],
        ],

        'Employee' => [
            'dashboard' => ['view'],
            'notifications' => ['view'],
            'courses' => ['view'],
            'attendance' => ['view'],
        ],
    ],

    /* Exposed for completeness/tests: the full action list. */
    'all_actions' => $all,
];
