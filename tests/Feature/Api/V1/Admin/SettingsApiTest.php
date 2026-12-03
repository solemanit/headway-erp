<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    // ---------------------------------------------------------------- public

    public function test_public_settings_need_no_authentication(): void
    {
        $response = $this->getJson('/api/v1/settings/public');

        $this->assertApiSuccess($response)->assertExactJson([
            'success' => true,
            'message' => null,
            'data' => [
                'institute_name' => 'Headway IT',
                'institute_tagline' => 'Professional IT Training Institute',
                'logo_url' => null,
                'currency_code' => 'BDT',
                'currency_symbol' => '৳',
                'date_format' => 'd M Y',
            ],
        ]);
    }

    public function test_public_settings_never_expose_private_settings(): void
    {
        app(SettingsService::class)->update(['address' => 'Dhanmondi, Dhaka', 'tax_rate' => '5', 'institute_name' => 'Headway IT Ltd']);

        $response = $this->getJson('/api/v1/settings/public');

        $response->assertJsonPath('data.institute_name', 'Headway IT Ltd')
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.tax_rate')
            ->assertJsonMissingPath('data.payment_method_accounts')
            ->assertJsonMissingPath('data.logo_path');
    }

    // ---------------------------------------------------------------- index

    public function test_index_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/settings'), 401);
    }

    public function test_index_requires_settings_view(): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->getJson('/api/v1/settings'), 403);
    }

    public function test_index_returns_grouped_settings_with_types(): void
    {
        $this->actingAsUserWithPermissions(['settings.view']);

        $response = $this->assertApiSuccess($this->getJson('/api/v1/settings'));

        $response->assertJsonPath('data.general.label', 'General')
            ->assertJsonPath('data.general.settings.0', [
                'key' => 'institute_name',
                'label' => 'Institute Name',
                'type' => 'string',
                'value' => 'Headway IT',
                'is_public' => true,
            ])
            ->assertJsonPath('data.finance.settings.0.key', 'financial_year_start_month')
            ->assertJsonPath('data.finance.settings.0.type', 'integer')
            ->assertJsonPath('data.finance.settings.0.value', 7)
            ->assertJsonPath('data.tax.settings.0.value', false)
            ->assertJsonPath('data.tax.settings.2.value', '0.00')
            ->assertJsonPath('data.documents.settings.1.value', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip']);

        $this->assertSame(
            ['general', 'localization', 'numbering', 'finance', 'tax', 'documents', 'notifications'],
            array_keys($response->json('data')),
        );
    }

    public function test_index_exposes_the_logo_as_a_url_not_a_path(): void
    {
        $this->actingAsRole('Administrator');
        app(SettingsService::class)->storeLogo(UploadedFile::fake()->image('logo.png'));
        $path = app(SettingsService::class)->get('logo_path');

        $response = $this->getJson('/api/v1/settings');

        $logo = collect($response->json('data.general.settings'))->firstWhere('key', 'logo_path');
        $this->assertSame('file', $logo['type']);
        $this->assertSame(Storage::disk('public')->url($path), $logo['value']);
    }

    public function test_deactivated_users_are_blocked(): void
    {
        $this->actingAsUserWithPermissions(['settings.view'], ['status' => UserStatus::Inactive]);

        $this->assertApiError($this->getJson('/api/v1/settings'), 403)->assertJsonPath('code', 'account_inactive');
    }

    // ---------------------------------------------------------------- update

    public function test_update_requires_authentication(): void
    {
        $this->assertApiError($this->putJson('/api/v1/settings', ['institute_name' => 'X']), 401);
    }

    public function test_update_requires_settings_manage(): void
    {
        $this->actingAsUserWithPermissions(['settings.view']);

        $this->assertApiError($this->putJson('/api/v1/settings', ['institute_name' => 'X']), 403);
        $this->assertDatabaseMissing('settings', ['key' => 'institute_name']);
    }

    public function test_partial_update_persists_typed_values_and_audits(): void
    {
        $user = $this->actingAsUserWithPermissions(['settings.manage']);

        $response = $this->putJson('/api/v1/settings', [
            'institute_name' => 'Headway IT Institute',
            'phone' => '+880 1711-000000',
            'invoice_prefix' => 'BIL',
            'tax_enabled' => true,
            'tax_rate' => 7.5,
            'invoice_due_days' => '10',
            'allowed_document_types' => ['pdf', 'xlsx'],
            'send_student_emails' => false,
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Settings updated successfully.')
            ->assertJsonPath('data.general.settings.0.value', 'Headway IT Institute')
            ->assertJsonPath('data.tax.settings.2.value', '7.50');

        $settings = app(SettingsService::class);
        $this->assertSame('Headway IT Institute', $settings->get('institute_name'));
        $this->assertSame('BIL', $settings->get('invoice_prefix'));
        $this->assertTrue($settings->get('tax_enabled'));
        $this->assertSame('7.50', $settings->get('tax_rate'));
        $this->assertSame(10, $settings->get('invoice_due_days'));
        $this->assertSame(['pdf', 'xlsx'], $settings->get('allowed_document_types'));
        $this->assertFalse($settings->get('send_student_emails'));
        // Untouched settings keep their defaults.
        $this->assertSame('RCT', $settings->get('receipt_prefix'));

        $log = AuditLog::query()->where('event', 'settings.updated')->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Headway IT', $log->old_values['institute_name']);
        $this->assertSame('Headway IT Institute', $log->new_values['institute_name']);
        $this->assertSame('0.00', $log->old_values['tax_rate']);
        $this->assertSame('7.50', $log->new_values['tax_rate']);
        $this->assertSame(false, $log->old_values['tax_enabled']);
    }

    public function test_payment_method_accounts_must_reference_postable_accounts(): void
    {
        $this->actingAsRole('Administrator');
        $now = now();
        DB::table('accounts')->insert([
            ['code' => '1110', 'name' => 'Cash in Hand', 'type' => 'asset', 'sub_type' => 'cash', 'is_group' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1120', 'name' => 'Mobile Financial Services', 'type' => 'asset', 'sub_type' => null, 'is_group' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1121', 'name' => 'bKash Account', 'type' => 'asset', 'sub_type' => 'mobile_wallet', 'is_group' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1131', 'name' => 'Main Bank Account', 'type' => 'asset', 'sub_type' => 'bank', 'is_group' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1199', 'name' => 'Old Wallet', 'type' => 'asset', 'sub_type' => 'mobile_wallet', 'is_group' => false, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $accounts = ['cash' => '1110', 'bkash' => '1121', 'nagad' => '1121', 'bank_transfer' => '1131', 'card' => '1131', 'other' => '1110'];

        $this->assertApiSuccess($this->putJson('/api/v1/settings', ['payment_method_accounts' => $accounts]));
        $this->assertSame($accounts, app(SettingsService::class)->get('payment_method_accounts'));

        $this->assertApiError($this->putJson('/api/v1/settings', ['payment_method_accounts' => ['nagad' => '1120'] + $accounts]), 422)
            ->assertJsonValidationErrors('payment_method_accounts.nagad');
        $this->assertApiError($this->putJson('/api/v1/settings', ['payment_method_accounts' => ['nagad' => '1199'] + $accounts]), 422)
            ->assertJsonValidationErrors('payment_method_accounts.nagad');
        $this->assertApiError($this->putJson('/api/v1/settings', ['payment_method_accounts' => ['nagad' => '9999'] + $accounts]), 422)
            ->assertJsonValidationErrors('payment_method_accounts.nagad');

        $missingCard = $accounts;
        unset($missingCard['card']);
        $this->assertApiError($this->putJson('/api/v1/settings', ['payment_method_accounts' => $missingCard]), 422)
            ->assertJsonValidationErrors('payment_method_accounts');
        $this->assertApiError($this->putJson('/api/v1/settings', ['payment_method_accounts' => $accounts + ['crypto' => '1110']]), 422)
            ->assertJsonValidationErrors('payment_method_accounts');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidUpdates(): array
    {
        return [
            'institute name required' => [['institute_name' => null], 'institute_name'],
            'institute name too long' => [['institute_name' => str_repeat('a', 151)], 'institute_name'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'invalid phone' => [['phone' => 'call me'], 'phone'],
            'invalid website' => [['website' => 'javascript:alert(1)'], 'website'],
            'lowercase currency code' => [['currency_code' => 'bdt'], 'currency_code'],
            'invalid timezone' => [['timezone' => 'Mars/Olympus'], 'timezone'],
            'unsupported date format' => [['date_format' => 'Y/m/d'], 'date_format'],
            'prefix with spaces' => [['invoice_prefix' => 'IN V'], 'invoice_prefix'],
            'prefix too long' => [['student_id_prefix' => 'ABCDEFGHIJK'], 'student_id_prefix'],
            'month out of range' => [['financial_year_start_month' => 13], 'financial_year_start_month'],
            'discount threshold above 100' => [['max_discount_without_approval_percent' => 120], 'max_discount_without_approval_percent'],
            'tax rate with 3 decimals' => [['tax_rate' => '5.125'], 'tax_rate'],
            'negative tax rate' => [['tax_rate' => -1], 'tax_rate'],
            'non boolean' => [['tax_enabled' => 'maybe'], 'tax_enabled'],
            'installments below 2' => [['default_installment_count' => 1], 'default_installment_count'],
            'unsafe document type' => [['allowed_document_types' => ['pdf', 'exe']], 'allowed_document_types.1'],
            'duplicate document type' => [['allowed_document_types' => ['pdf', 'pdf']], 'allowed_document_types.0'],
            'empty document types' => [['allowed_document_types' => []], 'allowed_document_types'],
            'document size too large' => [['document_max_size_mb' => 500], 'document_max_size_mb'],
            'logo path cannot be set' => [['logo_path' => 'settings/hack.png'], 'logo_path'],
            'unknown setting' => [['favourite_colour' => 'blue'], 'favourite_colour'],
            'empty body' => [[], 'settings'],
        ];
    }

    /** @param  array<string, mixed>  $payload */
    #[DataProvider('invalidUpdates')]
    public function test_update_validation(array $payload, string $errorKey): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->putJson('/api/v1/settings', $payload), 422)
            ->assertJsonValidationErrors($errorKey);

        $this->assertSame(0, AuditLog::query()->where('event', 'settings.updated')->count());
    }

    public function test_unknown_keys_reject_the_whole_update(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->putJson('/api/v1/settings', ['institute_name' => 'New', 'hacked' => true]), 422)
            ->assertJsonValidationErrors('hacked');

        $this->assertSame('Headway IT', app(SettingsService::class)->get('institute_name'));
    }

    public function test_logo_can_be_removed_by_sending_null(): void
    {
        $this->actingAsRole('Administrator');
        app(SettingsService::class)->storeLogo(UploadedFile::fake()->image('logo.png'));
        $path = app(SettingsService::class)->get('logo_path');

        $this->assertApiSuccess($this->putJson('/api/v1/settings', ['logo_path' => null]));

        Storage::disk('public')->assertMissing($path);
        $this->getJson('/api/v1/settings/public')->assertJsonPath('data.logo_url', null);
    }

    // ---------------------------------------------------------------- logo

    public function test_logo_upload_requires_authentication(): void
    {
        $this->assertApiError($this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png')]), 401);
    }

    public function test_logo_upload_requires_settings_manage(): void
    {
        $this->actingAsUserWithPermissions(['settings.view']);

        $this->assertApiError($this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png')]), 403);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_logo_upload_stores_on_the_public_disk_and_replaces_the_previous_logo(): void
    {
        $this->actingAsUserWithPermissions(['settings.manage']);

        $first = $this->assertApiSuccess($this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 300, 120)]))
            ->assertJsonPath('message', 'Logo uploaded successfully.');
        $firstPath = app(SettingsService::class)->get('logo_path');

        Storage::disk('public')->assertExists($firstPath);
        $this->assertSame(Storage::disk('public')->url($firstPath), $first->json('data.logo_url'));
        $this->getJson('/api/v1/settings/public')->assertJsonPath('data.logo_url', Storage::disk('public')->url($firstPath));

        $this->assertApiSuccess($this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.webp', 300, 120)]));
        $secondPath = app(SettingsService::class)->get('logo_path');

        $this->assertNotSame($firstPath, $secondPath);
        $this->assertStringEndsWith('.webp', $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        $this->assertSame(2, AuditLog::query()->where('event', 'settings.updated')->count());
    }

    public function test_logo_upload_validation(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->postJson('/api/v1/settings/logo', []), 422)->assertJsonValidationErrors('logo');
        $this->assertApiError($this->postJson('/api/v1/settings/logo', ['logo' => 'not-a-file']), 422)->assertJsonValidationErrors('logo');
        $this->assertApiError($this->postJson('/api/v1/settings/logo', [
            'logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
        ]), 422)->assertJsonValidationErrors('logo');
        $this->assertApiError($this->postJson('/api/v1/settings/logo', [
            'logo' => UploadedFile::fake()->image('huge.png')->size(2 * 1024 + 1),
        ]), 422)->assertJsonValidationErrors('logo');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull(app(SettingsService::class)->get('logo_path'));
    }

    public function test_php_script_disguised_as_an_image_is_rejected(): void
    {
        $this->actingAsRole('Administrator');
        $directory = storage_path('framework/testing/'.uniqid('logo-', true));
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/logo.png', '<?php echo shell_exec($_GET["c"]); ?>');

        try {
            $response = $this->postJson('/api/v1/settings/logo', [
                'logo' => new UploadedFile($directory.'/logo.png', 'logo.png', 'image/png', null, true),
            ]);
        } finally {
            File::deleteDirectory($directory);
        }

        $this->assertApiError($response, 422)->assertJsonValidationErrors('logo');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_logo_upload_is_rate_limited(): void
    {
        $this->actingAsRole('Administrator');

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image("logo{$i}.png")])->assertOk();
        }

        $this->assertApiError($this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png')]), 429);
    }
}
