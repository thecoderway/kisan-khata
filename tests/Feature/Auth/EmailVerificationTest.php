<?php

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\Auth\BrandedVerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_is_redirected_to_verification_notice_before_app_access(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->unverified()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('अपना ईमेल सत्यापित करें');
    }

    public function test_valid_signed_link_verifies_email_and_allows_dashboard_access(): void
    {
        Event::fake([Verified::class]);

        $shop = Shop::factory()->create();
        $user = User::factory()->unverified()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => 'verify@example.com',
        ]);

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->actingAs($user)
            ->get($url)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'आपका ईमेल पता सफलतापूर्वक सत्यापित हो गया है।');

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_invalid_or_modified_verification_link_is_rejected(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->unverified()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->actingAs($user)
            ->get($url.'&tampered=1')
            ->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_unverified_user_can_resend_branded_verification_email(): void
    {
        Notification::fake();

        $shop = Shop::factory()->create();
        $user = User::factory()->unverified()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('status', 'सत्यापन ईमेल दोबारा भेज दिया गया है। Mailtrap Inbox जाँचें।');

        Notification::assertSentTo($user, BrandedVerifyEmailNotification::class);
    }

    public function test_already_verified_legacy_users_keep_access_without_reverification(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }
}
