<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformPaymentSetting;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PlatformPaymentSettingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        return $this->actingAs($admin, 'admin')->withSession([
            'platform_admin_authenticated_at' => now()->timestamp,
            'platform_admin_last_activity_at' => now()->timestamp,
        ]);
    }

    public function test_platform_admin_can_configure_and_enable_upi_payment_details(): void
    {
        Storage::fake('tenant_private');

        $this->admin()
            ->get(route('admin.payment-settings.edit'))
            ->assertOk()
            ->assertSee('UPI भुगतान सेटिंग');

        $this->put(route('admin.payment-settings.update'), [
            'upi_id' => 'kisan@examplebank',
            'payee_name' => 'Kisan Khata Services',
            'instructions' => 'भुगतान के बाद UTR जमा करें।',
            'is_enabled' => '1',
            'qr_image' => UploadedFile::fake()->image('upi-qr.png'),
        ])->assertRedirect();

        $settings = PlatformPaymentSetting::query()->firstOrFail();

        $this->assertSame('kisan@examplebank', $settings->upi_id);
        $this->assertSame('Kisan Khata Services', $settings->payee_name);
        $this->assertTrue($settings->is_enabled);
        Storage::disk('tenant_private')->assertExists($settings->qr_image_path);
        $this->assertDatabaseHas('platform_admin_audit_events', [
            'event' => 'platform_payment_settings.updated',
        ]);
    }

    public function test_new_qr_is_cleaned_up_when_settings_save_fails(): void
    {
        Storage::fake('tenant_private');

        $oldPath = 'platform-payment/old-qr.png';
        Storage::disk('tenant_private')->put($oldPath, 'old QR');

        $settings = PlatformPaymentSetting::query()->create([
            'upi_id' => 'old@bank',
            'payee_name' => 'Old Payee',
            'qr_image_path' => $oldPath,
            'is_enabled' => true,
        ]);

        PlatformPaymentSetting::saving(function (): void {
            throw new RuntimeException('Simulated database save failure.');
        });

        $this->withoutExceptionHandling();

        try {
            $this->admin()->put(route('admin.payment-settings.update'), [
                'upi_id' => 'new@bank',
                'payee_name' => 'New Payee',
                'is_enabled' => '1',
                'qr_image' => UploadedFile::fake()->image('new-qr.png'),
            ]);

            $this->fail('Expected the settings save to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated database save failure.', $exception->getMessage());
        } finally {
            PlatformPaymentSetting::getEventDispatcher()->forget(
                'eloquent.saving: '.PlatformPaymentSetting::class,
            );
        }

        $this->assertSame($oldPath, $settings->fresh()->qr_image_path);
        Storage::disk('tenant_private')->assertExists($oldPath);
        $this->assertSame(
            [$oldPath],
            Storage::disk('tenant_private')->allFiles('platform-payment'),
        );
    }

    public function test_invalid_upi_id_is_rejected_and_existing_settings_are_unchanged(): void
    {
        $settings = PlatformPaymentSetting::query()->create([
            'upi_id' => 'valid@bank',
            'payee_name' => 'Valid Payee',
            'is_enabled' => false,
        ]);

        $this->admin()
            ->from(route('admin.payment-settings.edit'))
            ->put(route('admin.payment-settings.update'), [
                'upi_id' => 'not-a-valid-upi',
                'payee_name' => 'Changed Name',
                'is_enabled' => '1',
            ])
            ->assertSessionHasErrors('upi_id');

        $this->assertSame('valid@bank', $settings->fresh()->upi_id);
        $this->assertSame('Valid Payee', $settings->fresh()->payee_name);
    }

    public function test_shop_users_and_guests_cannot_manage_platform_payment_settings(): void
    {
        $this->get(route('admin.payment-settings.edit'))->assertRedirect(route('admin.login'));

        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.payment-settings.edit'))
            ->assertForbidden();
    }
}
