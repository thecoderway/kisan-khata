<?php

namespace Tests\Feature\Subscriptions;

use App\Models\PlatformPaymentSetting;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SubscriptionManualPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function owner(?Shop $shop = null, string $role = User::ROLE_OWNER): User
    {
        $shop ??= Shop::factory()->create();

        return User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function admin(): static
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession([
            'platform_admin_authenticated_at' => now()->timestamp,
            'platform_admin_last_activity_at' => now()->timestamp,
        ]);
    }

    private function enableUpiPayments(): void
    {
        PlatformPaymentSetting::query()->create([
            'upi_id' => 'kisan@examplebank',
            'payee_name' => 'Kisan Khata',
            'is_enabled' => true,
        ]);
    }

    private function plan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create([
            'slug' => 'paid-standard',
            'name' => 'Standard',
            'monthly_price' => '199.00',
            'annual_price' => '1999.00',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_owner_can_submit_payment_with_server_calculated_amount_and_private_screenshot(): void
    {
        Storage::fake('tenant_private');
        $this->enableUpiPayments();
        $shop = Shop::factory()->create();
        $owner = $this->owner($shop);
        $plan = $this->plan();

        $this->actingAs($owner)
            ->post(route('subscription.payments.store'), [
                'plan_id' => $plan->getKey(),
                'billing_interval' => 'annual',
                'amount' => '1.00',
                'utr' => 'ab123456789',
                'screenshot' => UploadedFile::fake()->image('payment.png'),
            ])
            ->assertRedirect(route('subscription.index'));

        $payment = SubscriptionPayment::query()->firstOrFail();

        $this->assertSame($shop->getKey(), $payment->shop_id);
        $this->assertSame('1999.00', $payment->amount);
        $this->assertSame('AB123456789', $payment->utr);
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
        Storage::disk('tenant_private')->assertExists($payment->screenshot_path);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_screenshot_is_cleaned_up_when_payment_record_creation_fails(): void
    {
        Storage::fake('tenant_private');
        $this->enableUpiPayments();

        $shop = Shop::factory()->create();
        $owner = $this->owner($shop);
        $plan = $this->plan();

        SubscriptionPayment::creating(function (): void {
            throw new RuntimeException('Simulated payment creation failure.');
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($owner)->post(route('subscription.payments.store'), [
                'plan_id' => $plan->getKey(),
                'billing_interval' => 'monthly',
                'utr' => 'CLEANUP123456',
                'screenshot' => UploadedFile::fake()->image('payment.png'),
            ]);

            $this->fail('Expected payment creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated payment creation failure.', $exception->getMessage());
        }

        $this->assertDatabaseCount('subscription_payments', 0);
        $this->assertSame(
            [],
            Storage::disk('tenant_private')->allFiles('subscription-payments'),
        );
    }

    public function test_owner_cannot_submit_payment_for_a_plan_that_is_already_active(): void
    {
        Storage::fake('tenant_private');
        $this->enableUpiPayments();
        $shop = Shop::factory()->create();
        $owner = $this->owner($shop);
        $plan = $this->plan();

        Subscription::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ]);

        $this->actingAs($owner)
            ->post(route('subscription.payments.store'), [
                'plan_id' => $plan->getKey(),
                'billing_interval' => 'monthly',
                'utr' => 'ACTIVEPLAN123',
                'screenshot' => UploadedFile::fake()->image('payment.png'),
            ])
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseCount('subscription_payments', 0);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_shop_owner_cannot_submit_for_another_shop_or_create_second_pending_payment(): void
    {
        Storage::fake('tenant_private');
        $this->enableUpiPayments();
        $shopA = Shop::factory()->create();
        $shopB = Shop::factory()->create();
        $owner = $this->owner($shopA);
        $plan = $this->plan();

        $payload = [
            'plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'utr' => 'UTR12345678',
            'screenshot' => UploadedFile::fake()->image('payment.png'),
        ];

        $this->actingAs($owner)->post(route('subscription.payments.store'), $payload)
            ->assertRedirect(route('subscription.index'));

        $this->assertDatabaseHas('subscription_payments', [
            'shop_id' => $shopA->getKey(),
            'utr' => 'UTR12345678',
        ]);
        $this->assertDatabaseMissing('subscription_payments', ['shop_id' => $shopB->getKey()]);

        $this->from(route('subscription.index'))
            ->post(route('subscription.payments.store'), [
                ...$payload,
                'utr' => 'UTR87654321',
                'screenshot' => UploadedFile::fake()->image('second.png'),
            ])
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_manager_cannot_submit_subscription_payment(): void
    {
        $manager = $this->owner(null, User::ROLE_MANAGER);

        $this->actingAs($manager)
            ->post(route('subscription.payments.store'), [])
            ->assertForbidden();
    }

    public function test_approving_payment_during_trial_converts_trial_immediately(): void
    {
        $this->travelTo(now()->setTimezone('UTC'));
        $shop = Shop::factory()->create(['timezone' => 'UTC']);
        $trialPlan = SubscriptionPlan::query()->where('slug', 'free-trial')->firstOrFail();
        $paidPlan = $this->plan();
        $trial = Subscription::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $trialPlan->getKey(),
            'billing_interval' => Subscription::BILLING_INTERVAL_TRIAL,
            'status' => Subscription::STATUS_TRIAL,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addDays(10),
            'trial_ends_at' => now()->addDays(10),
            'grace_ends_at' => now()->addDays(13),
        ]);
        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $paidPlan->getKey(),
            'billing_interval' => 'monthly',
            'amount' => '199.00',
            'currency' => 'INR',
            'utr' => 'TRIALCONVERT123',
            'screenshot_path' => 'subscription-payments/'.$shop->id.'/payment.png',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $this->admin()->post(route('admin.subscription-payments.approve', $payment))
            ->assertRedirect();

        $trial->refresh();
        $paid = Subscription::query()
            ->where('shop_id', $shop->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->firstOrFail();

        $this->assertSame(Subscription::STATUS_EXPIRED, $trial->status);
        $this->assertSame(now()->toDateTimeString(), $trial->ends_at->toDateTimeString());
        $this->assertSame(now()->toDateTimeString(), $paid->starts_at->toDateTimeString());
        $this->assertSame(now()->addMonthNoOverflow()->toDateTimeString(), $paid->ends_at->toDateTimeString());
        $this->assertSame($paidPlan->getKey(), $paid->subscription_plan_id);
        $this->assertNull($paid->grace_ends_at);
    }

    public function test_super_admin_approval_activates_subscription_once_and_audits_it(): void
    {
        Storage::fake('tenant_private');
        $shop = Shop::factory()->create();
        $plan = $this->plan();
        $path = UploadedFile::fake()->image('payment.png')->store('subscription-payments/'.$shop->id, 'tenant_private');
        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'amount' => '199.00',
            'currency' => 'INR',
            'utr' => 'APPROVE123456',
            'screenshot_path' => $path,
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $this->admin()->post(route('admin.subscription-payments.approve', $payment))
            ->assertRedirect();

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_APPROVED, $payment->status);
        $this->assertNotNull($payment->reviewed_by);
        $this->assertDatabaseHas('subscriptions', [
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'status' => Subscription::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('platform_admin_audit_events', ['event' => 'subscription_payment.approved']);

        $this->from(route('admin.subscription-payments.index'))
            ->post(route('admin.subscription-payments.approve', $payment))
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_super_admin_rejection_requires_reason_and_does_not_activate_subscription(): void
    {
        $shop = Shop::factory()->create();
        $plan = $this->plan();
        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'annual',
            'amount' => '1999.00',
            'currency' => 'INR',
            'utr' => 'REJECT123456',
            'screenshot_path' => 'subscription-payments/'.$shop->id.'/payment.png',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $this->admin()->from(route('admin.subscription-payments.index'))
            ->post(route('admin.subscription-payments.reject', $payment), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $this->post(route('admin.subscription-payments.reject', $payment), ['rejection_reason' => 'UTR bank record से match नहीं हुआ।'])
            ->assertRedirect();

        $this->assertSame(SubscriptionPayment::STATUS_REJECTED, $payment->fresh()->status);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseHas('platform_admin_audit_events', ['event' => 'subscription_payment.rejected']);
    }

    public function test_payment_history_is_limited_to_current_shop(): void
    {
        $shopA = Shop::factory()->create();
        $shopB = Shop::factory()->create();
        $owner = $this->owner($shopA);
        $plan = $this->plan();

        foreach ([[$shopA, 'SHOPA123456'], [$shopB, 'SHOPB123456']] as [$shop, $utr]) {
            SubscriptionPayment::query()->create([
                'shop_id' => $shop->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'billing_interval' => 'monthly',
                'amount' => '199.00',
                'currency' => 'INR',
                'utr' => $utr,
                'screenshot_path' => 'subscription-payments/'.$shop->id.'/payment.png',
                'status' => SubscriptionPayment::STATUS_PENDING,
                'submitted_at' => now(),
            ]);
        }

        $this->actingAs($owner)->get(route('subscription.index'))
            ->assertOk()
            ->assertSee('SHOPA123456')
            ->assertDontSee('SHOPB123456');
    }

    public function test_duplicate_utr_is_rejected(): void
    {
        Storage::fake('tenant_private');
        $this->enableUpiPayments();
        $owner = $this->owner();
        $plan = $this->plan();
        $payload = [
            'plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'utr' => 'DUPLICATE1234',
            'screenshot' => UploadedFile::fake()->image('payment.png'),
        ];

        $this->actingAs($owner)->post(route('subscription.payments.store'), $payload)
            ->assertRedirect(route('subscription.index'));

        $this->post(route('subscription.payments.store'), [
            ...$payload,
            'screenshot' => UploadedFile::fake()->image('second.png'),
        ])->assertSessionHasErrors('utr');

        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_shop_users_cannot_access_platform_payment_review_or_screenshot(): void
    {
        $shopUser = $this->owner();
        $shop = $shopUser->shop;
        $plan = $this->plan();
        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'amount' => '199.00',
            'currency' => 'INR',
            'utr' => 'PRIVATE123456',
            'screenshot_path' => 'subscription-payments/'.$shop->id.'/payment.png',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $this->actingAs($shopUser, 'admin')
            ->get(route('admin.subscription-payments.index'))
            ->assertForbidden();

        $this->get(route('admin.subscription-payments.screenshot', $payment))
            ->assertForbidden();
    }

    public function test_platform_admin_can_download_private_payment_screenshot(): void
    {
        Storage::fake('tenant_private');
        $shop = Shop::factory()->create();
        $plan = $this->plan();
        $path = UploadedFile::fake()->image('proof.png')->store('subscription-payments/'.$shop->id, 'tenant_private');
        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => 'monthly',
            'amount' => '199.00',
            'currency' => 'INR',
            'utr' => 'SCREENSHOT123',
            'screenshot_path' => $path,
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $this->admin()
            ->get(route('admin.subscription-payments.screenshot', $payment))
            ->assertOk()
            ->assertHeader('content-disposition');
    }
}
