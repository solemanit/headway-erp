<?php

namespace Tests\Unit\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Settings\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class SettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    private SettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings = app(SettingsService::class);
    }

    public function test_defaults_are_typed_and_need_no_seeding(): void
    {
        $this->assertSame(0, Setting::query()->count());

        $this->assertSame('Headway IT', $this->settings->get('institute_name'));
        $this->assertSame('৳', $this->settings->get('currency_symbol'));
        $this->assertSame(7, $this->settings->get('financial_year_start_month'));
        $this->assertSame('20.00', $this->settings->get('max_discount_without_approval_percent'));
        $this->assertSame('0.00', $this->settings->get('tax_rate'));
        $this->assertFalse($this->settings->get('tax_enabled'));
        $this->assertTrue($this->settings->get('send_student_emails'));
        $this->assertSame(['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip'], $this->settings->get('allowed_document_types'));
        $this->assertSame([
            'cash' => '1110', 'bkash' => '1121', 'nagad' => '1122',
            'bank_transfer' => '1131', 'card' => '1132', 'other' => '1110',
        ], $this->settings->get('payment_method_accounts'));
        $this->assertNull($this->settings->get('logo_path'));
    }

    public function test_every_documented_setting_has_a_definition(): void
    {
        $expected = [
            'general' => ['institute_name', 'institute_tagline', 'address', 'phone', 'email', 'website', 'logo_path'],
            'localization' => ['currency_code', 'currency_symbol', 'timezone', 'date_format'],
            'numbering' => ['student_id_prefix', 'invoice_prefix', 'receipt_prefix', 'enrollment_prefix', 'expense_prefix', 'employee_prefix'],
            'finance' => ['financial_year_start_month', 'max_discount_without_approval_percent', 'invoice_due_days', 'default_installment_count', 'payment_method_accounts', 'invoice_terms', 'receipt_note'],
            'tax' => ['tax_enabled', 'tax_label', 'tax_rate', 'tax_registration_no'],
            'documents' => ['document_max_size_mb', 'allowed_document_types', 'image_max_size_mb'],
            'notifications' => ['reminder_days_before', 'overdue_reminder_interval_days', 'send_student_emails'],
        ];

        foreach ($expected as $group => $keys) {
            $this->assertSame($keys, array_keys($this->settings->group($group)), "Group [{$group}]");
        }

        foreach ($this->settings->definitions() as $key => $definition) {
            $this->assertContains($definition['type'], Setting::TYPES, "Type of [{$key}]");
            $this->assertIsArray($definition['rules'] ?? null, "Rules of [{$key}]");
            $this->assertArrayHasKey('default', $definition, "Default of [{$key}]");
        }
    }

    public function test_get_falls_back_to_the_given_default(): void
    {
        $this->assertSame('fallback', $this->settings->get('not_a_setting', 'fallback'));
        $this->assertNull($this->settings->get('not_a_setting'));
        $this->assertSame('n/a', $this->settings->get('address', 'n/a'));
        $this->assertSame('n/a', setting('address', 'n/a'));
    }

    public function test_global_helper_reads_settings(): void
    {
        $this->assertSame('HIT', setting('student_id_prefix'));

        $this->settings->set('student_id_prefix', 'HWY');

        $this->assertSame('HWY', setting('student_id_prefix'));
    }

    public function test_set_persists_and_casts_values(): void
    {
        $this->settings->update([
            'institute_name' => 'Headway IT Institute',
            'invoice_due_days' => '15',
            'tax_rate' => '7.5',
            'tax_enabled' => '1',
            'allowed_document_types' => ['pdf', 'docx'],
        ]);

        $this->assertSame('Headway IT Institute', $this->settings->get('institute_name'));
        $this->assertSame(15, $this->settings->get('invoice_due_days'));
        $this->assertSame('7.50', $this->settings->get('tax_rate'));
        $this->assertTrue($this->settings->get('tax_enabled'));
        $this->assertSame(['pdf', 'docx'], $this->settings->get('allowed_document_types'));

        $this->assertDatabaseHas('settings', ['key' => 'tax_rate', 'value' => '7.50', 'type' => 'decimal', 'group' => 'tax']);
        $this->assertDatabaseHas('settings', ['key' => 'tax_enabled', 'value' => '1', 'type' => 'boolean']);
        $this->assertDatabaseHas('settings', ['key' => 'allowed_document_types', 'value' => '["pdf","docx"]', 'type' => 'json']);
        $this->assertDatabaseHas('settings', ['key' => 'institute_name', 'is_public' => true]);

        // A fresh instance (next request) with an empty cache reads the persisted values.
        Cache::forget(SettingsService::CACHE_KEY);
        $fresh = $this->freshService();
        $this->assertSame('7.50', $fresh->get('tax_rate'));
        $this->assertSame(15, $fresh->get('invoice_due_days'));
        $this->assertTrue($fresh->get('tax_enabled'));
        $this->assertTrue($fresh->get('send_student_emails'));
    }

    public function test_update_audits_only_changed_keys_in_one_entry(): void
    {
        $changes = $this->settings->update([
            'institute_name' => 'Headway IT',      // unchanged default
            'invoice_prefix' => 'BIL',
            'tax_enabled' => true,
        ]);

        $this->assertSame(['invoice_prefix' => 'INV', 'tax_enabled' => false], $changes['old']);
        $this->assertSame(['invoice_prefix' => 'BIL', 'tax_enabled' => true], $changes['new']);
        $this->assertDatabaseMissing('settings', ['key' => 'institute_name']);

        $log = AuditLog::query()->where('event', 'settings.updated')->sole();
        $this->assertSame(['invoice_prefix' => 'INV', 'tax_enabled' => false], $log->old_values);
        $this->assertSame(['invoice_prefix' => 'BIL', 'tax_enabled' => true], $log->new_values);
        $this->assertSame(['keys' => ['invoice_prefix', 'tax_enabled']], $log->meta);
    }

    public function test_noop_update_writes_nothing(): void
    {
        $changes = $this->settings->update(['institute_name' => 'Headway IT']);

        $this->assertSame(['old' => [], 'new' => []], $changes);
        $this->assertSame(0, Setting::query()->count());
        $this->assertSame(0, AuditLog::query()->where('event', 'settings.updated')->count());
    }

    public function test_values_are_cached_and_invalidated_on_write(): void
    {
        $this->settings->get('institute_name');
        $this->assertTrue(Cache::has(SettingsService::CACHE_KEY));

        $other = $this->freshService();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $other->get('institute_name');
        $other->get('tax_rate');
        $this->assertSame([], DB::getQueryLog(), 'Cached settings must not hit the database.');

        $this->settings->set('institute_name', 'New Name');

        $this->assertFalse(Cache::has(SettingsService::CACHE_KEY));
        $this->assertSame('New Name', $this->settings->get('institute_name'));
        $this->assertSame('New Name', $this->freshService()->get('institute_name'));
    }

    public function test_cache_is_flushed_again_when_an_outer_transaction_commits(): void
    {
        DB::transaction(function (): void {
            $this->settings->set('tax_label', 'GST');

            // Another process reading before the commit would cache the old value...
            Cache::forever(SettingsService::CACHE_KEY, []);
        });

        // ...but the after-commit flush drops it.
        $this->assertFalse(Cache::has(SettingsService::CACHE_KEY));
        $this->assertSame('GST', $this->freshService()->get('tax_label'));
    }

    public function test_unknown_keys_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown setting(s): favourite_colour.');

        $this->settings->update(['favourite_colour' => 'blue']);
    }

    public function test_invalid_typed_values_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->settings->set('invoice_due_days', 'seven');
    }

    public function test_public_settings_expose_only_public_keys_and_logo_url(): void
    {
        $this->assertSame([
            'institute_name' => 'Headway IT',
            'institute_tagline' => 'Professional IT Training Institute',
            'logo_url' => null,
            'currency_code' => 'BDT',
            'currency_symbol' => '৳',
            'date_format' => 'd M Y',
        ], $this->settings->public());
    }

    public function test_grouped_settings_include_metadata(): void
    {
        $grouped = $this->settings->grouped();

        $this->assertSame(['general', 'localization', 'numbering', 'finance', 'tax', 'documents', 'notifications'], array_keys($grouped));
        $this->assertSame('General', $grouped['general']['label']);

        $taxRate = collect($grouped['tax']['settings'])->firstWhere('key', 'tax_rate');
        $this->assertSame(['key' => 'tax_rate', 'label' => 'Tax Rate (%)', 'type' => 'decimal', 'value' => '0.00', 'is_public' => false], $taxRate);

        $dateFormat = collect($grouped['localization']['settings'])->firstWhere('key', 'date_format');
        $this->assertContains(['value' => 'd/m/Y', 'label' => '01/12/2026'], $dateFormat['options']);
    }

    public function test_logo_is_stored_on_the_public_disk_and_replaced(): void
    {
        Storage::fake('public');

        $firstUrl = $this->settings->storeLogo(UploadedFile::fake()->image('logo.png', 200, 80));
        $firstPath = $this->settings->get('logo_path');

        Storage::disk('public')->assertExists($firstPath);
        $this->assertStringStartsWith('settings/', $firstPath);
        $this->assertSame(Storage::disk('public')->url($firstPath), $firstUrl);
        $this->assertSame($firstUrl, $this->settings->public()['logo_url']);
        $this->assertSame(Storage::disk('public')->path($firstPath), $this->settings->localFilePath('logo_path'));

        $this->settings->storeLogo(UploadedFile::fake()->image('new-logo.jpg', 200, 80));
        $secondPath = $this->settings->get('logo_path');

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);

        $this->settings->set('logo_path', null);
        Storage::disk('public')->assertMissing($secondPath);
        $this->assertNull($this->settings->public()['logo_url']);
    }

    public function test_seeder_inserts_defaults_without_overwriting_existing_values(): void
    {
        $this->settings->set('institute_name', 'Custom Name');

        $this->seed(SettingsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->assertSame(count($this->settings->definitions()), Setting::query()->count());
        $this->assertDatabaseHas('settings', ['key' => 'institute_name', 'value' => 'Custom Name']);
        $this->assertDatabaseHas('settings', ['key' => 'invoice_prefix', 'value' => 'INV', 'group' => 'numbering', 'type' => 'string']);
        $this->assertDatabaseHas('settings', ['key' => 'send_student_emails', 'value' => '1', 'type' => 'boolean']);
        $this->assertDatabaseHas('settings', ['key' => 'address', 'value' => null]);

        $this->assertSame('Custom Name', $this->freshService()->get('institute_name'));
        $this->assertSame(7, $this->freshService()->get('financial_year_start_month'));
    }

    /** A new service instance, as the next request or queued job would get. */
    private function freshService(): SettingsService
    {
        $this->app->forgetScopedInstances();

        return $this->app->make(SettingsService::class);
    }
}
