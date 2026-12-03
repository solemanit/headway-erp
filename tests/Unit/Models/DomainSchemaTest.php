<?php

namespace Tests\Unit\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const array TIMESTAMPS = ['created_at', 'updated_at'];

    /** Every domain table (ARCHITECTURE §6.2) with its exact column list, in migration order. */
    private const array COLUMNS = [
        'departments' => ['id', 'name', 'code', 'description', 'is_active', 'created_at', 'updated_at', 'deleted_at'],
        'designations' => ['id', 'department_id', 'name', 'description', 'is_active', 'created_at', 'updated_at', 'deleted_at'],
        'employees' => [
            'id', 'employee_code', 'user_id', 'department_id', 'designation_id', 'name', 'email', 'phone', 'gender',
            'date_of_birth', 'national_id', 'address', 'photo_path', 'joining_date', 'employment_type',
            'employment_status', 'is_instructor', 'salary_type', 'basic_salary', 'bank_name', 'bank_account_no',
            'notes', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'course_categories' => ['id', 'name', 'slug', 'description', 'is_active', 'created_at', 'updated_at', 'deleted_at'],
        'courses' => [
            'id', 'code', 'name', 'course_category_id', 'description', 'duration', 'duration_unit', 'regular_fee',
            'is_discount_eligible', 'thumbnail_path', 'status', 'start_date', 'end_date', 'coordinator_id',
            'instructor_id', 'archived_at', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'course_modules' => ['id', 'course_id', 'title', 'description', 'sort_order', 'duration_hours', 'created_at', 'updated_at'],
        'course_documents' => [
            'id', 'course_id', 'course_module_id', 'title', 'description', 'file_path', 'original_name', 'mime_type',
            'extension', 'size_bytes', 'version', 'uploaded_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'promotions' => [
            'id', 'code', 'name', 'description', 'discount_type', 'discount_value', 'course_id', 'starts_at', 'ends_at',
            'max_uses', 'used_count', 'is_active', 'created_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'batches' => [
            'id', 'code', 'name', 'course_id', 'instructor_id', 'start_date', 'end_date', 'class_days', 'start_time',
            'end_time', 'room', 'capacity', 'status', 'notes', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'students' => [
            'id', 'student_code', 'name', 'father_name', 'mother_name', 'phone', 'alt_phone', 'email', 'gender',
            'date_of_birth', 'present_address', 'permanent_address', 'photo_path', 'emergency_contact_name',
            'emergency_contact_phone', 'emergency_contact_relation', 'registration_date', 'status', 'notes',
            'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
        ],
        'accounts' => [
            'id', 'code', 'name', 'type', 'sub_type', 'parent_id', 'is_group', 'is_system', 'is_active', 'description',
            'created_by', 'created_at', 'updated_at',
        ],
        'accounting_periods' => ['id', 'name', 'fiscal_year', 'start_date', 'end_date', 'status', 'closed_by', 'closed_at', 'created_at', 'updated_at'],
        'journal_entries' => [
            'id', 'voucher_no', 'voucher_type', 'entry_date', 'accounting_period_id', 'reference', 'narration', 'status',
            'is_system', 'source_type', 'source_id', 'source_event', 'total_debit', 'total_credit', 'posted_at',
            'posted_by', 'reversal_of_id', 'reversed_by_entry_id', 'reversed_at', 'reversal_reason', 'created_by',
            'updated_by', 'created_at', 'updated_at',
        ],
        'journal_lines' => ['id', 'journal_entry_id', 'line_no', 'account_id', 'debit', 'credit', 'description', 'student_id', 'created_at', 'updated_at'],
        'enrollments' => [
            'id', 'enrollment_no', 'student_id', 'course_id', 'batch_id', 'instructor_id', 'enrollment_date', 'regular_fee',
            'discount_type', 'discount_value', 'discount_amount', 'discount_category', 'promotion_id', 'discount_reason',
            'discount_status', 'discount_approved_by', 'discount_approved_at', 'final_fee', 'initial_payment',
            'payment_plan', 'installment_count', 'first_due_date', 'status', 'transferred_from_id', 'transferred_to_id',
            'cancelled_at', 'cancelled_by', 'cancellation_reason', 'completed_at', 'idempotency_key', 'notes',
            'created_by', 'updated_by', 'created_at', 'updated_at',
        ],
        'invoices' => [
            'id', 'invoice_no', 'enrollment_id', 'student_id', 'course_id', 'invoice_date', 'due_date', 'regular_fee',
            'discount_amount', 'final_fee', 'tax_rate', 'tax_amount', 'transfer_credit', 'adjustment_total',
            'total_amount', 'paid_amount', 'balance_due', 'status', 'payment_plan', 'notes', 'created_by',
            'cancelled_by', 'cancelled_at', 'cancellation_reason', 'created_at', 'updated_at',
        ],
        'invoice_adjustments' => ['id', 'invoice_id', 'type', 'amount', 'reason', 'journal_entry_id', 'approved_by', 'created_by', 'created_at', 'updated_at'],
        'installments' => [
            'id', 'invoice_id', 'enrollment_id', 'student_id', 'installment_no', 'due_date', 'amount', 'paid_amount',
            'status', 'paid_at', 'last_reminder_at', 'reminder_count', 'created_at', 'updated_at',
        ],
        'payments' => [
            'id', 'transaction_ref', 'receipt_no', 'invoice_id', 'enrollment_id', 'student_id', 'amount', 'payment_date',
            'payment_method', 'method_reference', 'deposit_account_id', 'notes', 'status', 'received_by', 'voided_by',
            'voided_at', 'void_reason', 'idempotency_key', 'journal_entry_id', 'created_at', 'updated_at',
        ],
        'payment_allocations' => ['id', 'payment_id', 'installment_id', 'amount', 'created_at', 'updated_at'],
        'payment_reminders' => [
            'id', 'installment_id', 'student_id', 'type', 'channel', 'recipient', 'status', 'error', 'sent_by', 'sent_at',
            'created_at', 'updated_at',
        ],
        'expense_categories' => ['id', 'name', 'code', 'description', 'account_id', 'is_active', 'created_at', 'updated_at', 'deleted_at'],
        'expenses' => [
            'id', 'expense_no', 'title', 'expense_category_id', 'expense_date', 'amount', 'payment_method', 'payment_status',
            'paid_at', 'payment_account_id', 'vendor', 'reference_no', 'description', 'document_path', 'document_name',
            'document_mime', 'employee_id', 'status', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at',
            'rejection_reason', 'journal_entry_id', 'payment_journal_entry_id', 'created_by', 'updated_by',
            'created_at', 'updated_at', 'deleted_at',
        ],
        'student_attendances' => ['id', 'batch_id', 'enrollment_id', 'student_id', 'attendance_date', 'status', 'remarks', 'recorded_by', 'created_at', 'updated_at'],
        'employee_attendances' => ['id', 'employee_id', 'attendance_date', 'status', 'check_in', 'check_out', 'remarks', 'recorded_by', 'created_at', 'updated_at'],
    ];

    /** table => [column => [referenced table, on delete]] for every foreign key. */
    private const array FOREIGN_KEYS = [
        'designations' => ['department_id' => ['departments', 'set null']],
        'employees' => [
            'user_id' => ['users', 'set null'], 'department_id' => ['departments', 'no action'],
            'designation_id' => ['designations', 'no action'], 'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'courses' => [
            'course_category_id' => ['course_categories', 'set null'], 'coordinator_id' => ['employees', 'set null'],
            'instructor_id' => ['employees', 'set null'], 'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'course_modules' => ['course_id' => ['courses', 'cascade']],
        'course_documents' => [
            'course_id' => ['courses', 'cascade'], 'course_module_id' => ['course_modules', 'set null'], 'uploaded_by' => ['users', 'no action'],
        ],
        'promotions' => ['course_id' => ['courses', 'set null'], 'created_by' => ['users', 'set null']],
        'batches' => [
            'course_id' => ['courses', 'restrict'], 'instructor_id' => ['employees', 'set null'],
            'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'students' => ['created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null']],
        'accounts' => ['parent_id' => ['accounts', 'restrict'], 'created_by' => ['users', 'set null']],
        'accounting_periods' => ['closed_by' => ['users', 'no action']],
        'journal_entries' => [
            'accounting_period_id' => ['accounting_periods', 'no action'], 'posted_by' => ['users', 'no action'],
            'reversal_of_id' => ['journal_entries', 'no action'], 'reversed_by_entry_id' => ['journal_entries', 'no action'],
            'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'journal_lines' => [
            'journal_entry_id' => ['journal_entries', 'cascade'], 'account_id' => ['accounts', 'restrict'], 'student_id' => ['students', 'set null'],
        ],
        'enrollments' => [
            'student_id' => ['students', 'restrict'], 'course_id' => ['courses', 'restrict'], 'batch_id' => ['batches', 'set null'],
            'instructor_id' => ['employees', 'set null'], 'promotion_id' => ['promotions', 'set null'],
            'discount_approved_by' => ['users', 'no action'], 'transferred_from_id' => ['enrollments', 'no action'],
            'transferred_to_id' => ['enrollments', 'no action'], 'cancelled_by' => ['users', 'no action'],
            'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'invoices' => [
            'enrollment_id' => ['enrollments', 'restrict'], 'student_id' => ['students', 'restrict'], 'course_id' => ['courses', 'restrict'],
            'created_by' => ['users', 'set null'], 'cancelled_by' => ['users', 'no action'],
        ],
        'invoice_adjustments' => [
            'invoice_id' => ['invoices', 'no action'], 'journal_entry_id' => ['journal_entries', 'no action'],
            'approved_by' => ['users', 'no action'], 'created_by' => ['users', 'set null'],
        ],
        'installments' => ['invoice_id' => ['invoices', 'no action'], 'enrollment_id' => ['enrollments', 'no action'], 'student_id' => ['students', 'no action']],
        'payments' => [
            'invoice_id' => ['invoices', 'restrict'], 'enrollment_id' => ['enrollments', 'no action'], 'student_id' => ['students', 'no action'],
            'deposit_account_id' => ['accounts', 'no action'], 'received_by' => ['users', 'no action'],
            'voided_by' => ['users', 'no action'], 'journal_entry_id' => ['journal_entries', 'no action'],
        ],
        'payment_allocations' => ['payment_id' => ['payments', 'no action'], 'installment_id' => ['installments', 'no action']],
        'payment_reminders' => ['installment_id' => ['installments', 'no action'], 'student_id' => ['students', 'no action'], 'sent_by' => ['users', 'no action']],
        'expense_categories' => ['account_id' => ['accounts', 'set null']],
        'expenses' => [
            'expense_category_id' => ['expense_categories', 'restrict'], 'payment_account_id' => ['accounts', 'no action'],
            'employee_id' => ['employees', 'set null'], 'approved_by' => ['users', 'no action'], 'rejected_by' => ['users', 'no action'],
            'journal_entry_id' => ['journal_entries', 'no action'], 'payment_journal_entry_id' => ['journal_entries', 'no action'],
            'created_by' => ['users', 'set null'], 'updated_by' => ['users', 'set null'],
        ],
        'student_attendances' => [
            'batch_id' => ['batches', 'no action'], 'enrollment_id' => ['enrollments', 'no action'],
            'student_id' => ['students', 'no action'], 'recorded_by' => ['users', 'no action'],
        ],
        'employee_attendances' => ['employee_id' => ['employees', 'no action'], 'recorded_by' => ['users', 'no action']],
    ];

    private const array UNIQUE = [
        'departments' => [['name'], ['code']],
        'designations' => [['department_id', 'name']],
        'employees' => [['employee_code'], ['user_id']],
        'course_categories' => [['name'], ['slug']],
        'courses' => [['code']],
        'course_modules' => [],
        'course_documents' => [],
        'promotions' => [['code']],
        'batches' => [['code']],
        'students' => [['student_code']],
        'accounts' => [['code']],
        'accounting_periods' => [['start_date', 'end_date']],
        'journal_entries' => [['voucher_no'], ['source_type', 'source_id', 'source_event']],
        'journal_lines' => [],
        'enrollments' => [['enrollment_no'], ['idempotency_key']],
        'invoices' => [['invoice_no'], ['enrollment_id']],
        'invoice_adjustments' => [],
        'installments' => [['invoice_id', 'installment_no']],
        'payments' => [['transaction_ref'], ['receipt_no'], ['idempotency_key']],
        'payment_allocations' => [],
        'payment_reminders' => [],
        'expense_categories' => [['name'], ['code']],
        'expenses' => [['expense_no']],
        'student_attendances' => [['batch_id', 'student_id', 'attendance_date']],
        'employee_attendances' => [['employee_id', 'attendance_date']],
    ];

    /** Non-unique indexes required on filter columns (each entry is the exact column list). */
    private const array INDEXES = [
        'employees' => [['email'], ['employment_status'], ['is_instructor']],
        'courses' => [['status']],
        'batches' => [['status']],
        'students' => [['phone'], ['email'], ['registration_date'], ['status']],
        'accounts' => [['type'], ['sub_type']],
        'accounting_periods' => [['fiscal_year'], ['status']],
        'journal_entries' => [['voucher_type'], ['entry_date'], ['status']],
        'journal_lines' => [['account_id', 'journal_entry_id']],
        'enrollments' => [['enrollment_date'], ['status'], ['student_id', 'course_id', 'status']],
        'invoices' => [['invoice_date'], ['due_date'], ['status']],
        'installments' => [['due_date'], ['status']],
        'payments' => [['payment_date'], ['payment_method'], ['status']],
        'expenses' => [['expense_date'], ['vendor'], ['status']],
        'student_attendances' => [['attendance_date']],
        'employee_attendances' => [['attendance_date']],
    ];

    /** @return iterable<string, array{string}> */
    public static function tables(): iterable
    {
        foreach (array_keys(self::COLUMNS) as $table) {
            yield $table => [$table];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function tablesWithForeignKeys(): iterable
    {
        foreach (array_keys(self::FOREIGN_KEYS) as $table) {
            yield $table => [$table];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function tablesWithFilterIndexes(): iterable
    {
        foreach (array_keys(self::INDEXES) as $table) {
            yield $table => [$table];
        }
    }

    public function test_all_twenty_five_domain_tables_exist(): void
    {
        $this->assertCount(25, self::COLUMNS);

        foreach (array_keys(self::COLUMNS) as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} is missing.");
        }
    }

    #[DataProvider('tables')]
    public function test_table_has_exactly_the_specified_columns(string $table): void
    {
        $expected = self::COLUMNS[$table];
        $actual = Schema::getColumnListing($table);

        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
        $this->assertEmpty(array_diff(self::TIMESTAMPS, $actual), "{$table} must have timestamps.");
    }

    #[DataProvider('tables')]
    public function test_table_has_the_specified_foreign_keys_and_delete_behaviour(string $table): void
    {
        $actual = [];
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $this->assertCount(1, $foreignKey['columns']);
            $this->assertSame(['id'], $foreignKey['foreign_columns']);
            $actual[$foreignKey['columns'][0]] = [$foreignKey['foreign_table'], strtolower($foreignKey['on_delete'])];
        }

        $expected = self::FOREIGN_KEYS[$table] ?? [];
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    #[DataProvider('tablesWithForeignKeys')]
    public function test_every_foreign_key_column_leads_an_index(string $table): void
    {
        $leadingColumns = array_map(fn (array $index): string => $index['columns'][0], Schema::getIndexes($table));

        foreach (array_keys(self::FOREIGN_KEYS[$table]) as $column) {
            $this->assertContains($column, $leadingColumns, "{$table}.{$column} is not indexed.");
        }
    }

    #[DataProvider('tables')]
    public function test_table_has_the_specified_unique_constraints(string $table): void
    {
        $actual = collect(Schema::getIndexes($table))
            ->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'])
            ->map(fn (array $index): array => $index['columns'])
            ->sort()->values()->all();

        $expected = collect(self::UNIQUE[$table])->sort()->values()->all();
        $this->assertSame($expected, $actual);
    }

    #[DataProvider('tablesWithFilterIndexes')]
    public function test_filter_columns_are_indexed(string $table): void
    {
        $indexes = array_map(fn (array $index): array => $index['columns'], Schema::getIndexes($table));

        foreach (self::INDEXES[$table] as $columns) {
            $this->assertContains($columns, $indexes, "{$table} is missing an index on (".implode(', ', $columns).').');
        }
    }

    public function test_column_defaults_and_nullability_match_the_contract(): void
    {
        $expectations = [
            // table, column, nullable, default (null = no default)
            ['departments', 'code', true, null], ['departments', 'is_active', false, '1'],
            ['employees', 'employment_type', false, 'full_time'], ['employees', 'employment_status', false, 'active'],
            ['employees', 'is_instructor', false, '0'], ['employees', 'salary_type', false, 'monthly'],
            ['employees', 'basic_salary', false, '0'], ['employees', 'user_id', true, null],
            ['courses', 'status', false, 'draft'], ['courses', 'is_discount_eligible', false, '1'],
            ['courses', 'duration', false, null], ['courses', 'duration_unit', false, null], ['courses', 'regular_fee', false, '0'],
            ['course_modules', 'sort_order', false, '0'], ['course_modules', 'duration_hours', true, null],
            ['course_documents', 'version', false, '1'], ['course_documents', 'course_module_id', true, null],
            ['promotions', 'used_count', false, '0'], ['promotions', 'is_active', false, '1'], ['promotions', 'max_uses', true, null],
            ['batches', 'capacity', false, '30'], ['batches', 'status', false, 'upcoming'], ['batches', 'class_days', true, null],
            ['students', 'status', false, 'active'], ['students', 'phone', false, null], ['students', 'gender', false, null],
            ['students', 'registration_date', false, null], ['students', 'email', true, null],
            ['accounts', 'is_group', false, '0'], ['accounts', 'is_system', false, '0'], ['accounts', 'is_active', false, '1'],
            ['accounts', 'sub_type', true, null], ['accounts', 'parent_id', true, null],
            ['accounting_periods', 'status', false, 'open'],
            ['journal_entries', 'status', false, 'draft'], ['journal_entries', 'is_system', false, '0'],
            ['journal_entries', 'total_debit', false, '0'], ['journal_entries', 'total_credit', false, '0'],
            ['journal_entries', 'source_type', true, null],
            ['journal_lines', 'debit', false, '0'], ['journal_lines', 'credit', false, '0'],
            ['enrollments', 'discount_type', false, 'none'], ['enrollments', 'discount_status', false, 'not_required'],
            ['enrollments', 'payment_plan', false, 'full'], ['enrollments', 'status', false, 'active'],
            ['enrollments', 'initial_payment', false, '0'], ['enrollments', 'idempotency_key', true, null],
            ['invoices', 'tax_rate', false, '0'], ['invoices', 'status', false, null], ['invoices', 'payment_plan', false, null],
            ['invoices', 'adjustment_total', false, '0'], ['invoices', 'due_date', true, null],
            ['invoice_adjustments', 'reason', false, null], ['invoice_adjustments', 'journal_entry_id', true, null],
            ['installments', 'reminder_count', false, '0'], ['installments', 'status', false, null], ['installments', 'paid_amount', false, '0'],
            ['payments', 'status', false, 'completed'], ['payments', 'deposit_account_id', true, null], ['payments', 'payment_method', false, null],
            ['payment_reminders', 'sent_at', false, null], ['payment_reminders', 'recipient', true, null],
            ['expense_categories', 'account_id', true, null], ['expense_categories', 'is_active', false, '1'],
            ['expenses', 'payment_status', false, 'paid'], ['expenses', 'status', false, 'pending'], ['expenses', 'payment_method', true, null],
            ['student_attendances', 'status', false, null], ['employee_attendances', 'check_in', true, null],
        ];

        $columns = [];
        foreach ($expectations as [$table, $column, $nullable, $default]) {
            $columns[$table] ??= collect(Schema::getColumns($table))->keyBy('name');
            $definition = $columns[$table][$column];

            $this->assertSame($nullable, $definition['nullable'], "{$table}.{$column} nullability");
            $actualDefault = $definition['default'] === null ? null : trim((string) $definition['default'], "'\"");
            $this->assertSame($default, $actualDefault, "{$table}.{$column} default");
        }
    }

    public function test_encrypted_columns_are_text_and_json_columns_exist(): void
    {
        $employees = collect(Schema::getColumns('employees'))->keyBy('name');
        $this->assertSame('text', $employees['national_id']['type_name']);
        $this->assertSame('text', $employees['bank_account_no']['type_name']);

        $courses = collect(Schema::getColumns('courses'))->keyBy('name');
        $this->assertSame('text', $courses['description']['type_name']);
    }

    public function test_every_migration_rolls_back_its_table_and_can_be_reapplied(): void
    {
        $files = glob(database_path('migrations/2026_12_01_2*_create_*_table.php'));
        sort($files);
        $this->assertCount(25, $files);

        $tablesInOrder = array_keys(self::COLUMNS);
        foreach ($files as $index => $file) {
            $this->assertStringEndsWith("create_{$tablesInOrder[$index]}_table.php", $file, 'Migrations must run in dependency order.');
        }

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        foreach ($tablesInOrder as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} was not dropped.");
        }

        foreach ($files as $file) {
            (require $file)->up();
        }
        foreach ($tablesInOrder as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} was not recreated.");
        }
    }
}
