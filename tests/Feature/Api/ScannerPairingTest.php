<?php

namespace Tests\Feature\Api;

use App\Models\ScannerPairingSession;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScannerPairingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_mobile_user_can_pair_once_and_send_barcode_events_to_owning_laptop(): void
    {
        $shop = Shop::factory()->create();
        $laptopUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $mobileUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $pairing = $this->actingAs($laptopUser)
            ->postJson('/scanner/pairing')
            ->assertCreated()
            ->assertJsonStructure(['data' => ['session_id', 'pairing_token', 'expires_at']])
            ->json('data');

        $mobileToken = $mobileUser->createToken('scanner-test', ['app'])->plainTextToken;

        $this->app['auth']->forgetGuards();

        $paired = $this->withToken($mobileToken)
            ->postJson('/api/v1/scanner/pair', [
                'pairing_token' => $pairing['pairing_token'],
                'device_name' => 'Android phone',
            ])->assertCreated()
            ->json('data');

        $this->withHeader('X-Scanner-Device-Secret', $paired['device_secret'])
            ->withToken($mobileToken)
            ->postJson('/api/v1/scanner/'.$paired['session_id'].'/scans', ['barcode' => '001234567890', 'context' => 'product_search'])
            ->assertAccepted();

        $this->actingAs($laptopUser)
            ->getJson('/scanner/'.$pairing['session_id'].'/events?after_id=0')
            ->assertOk()
            ->assertJsonPath('data.0.barcode', '001234567890')
            ->assertJsonPath('data.0.context', 'product_search')
            ->assertJsonPath('connected', true);

        $this->app['auth']->forgetGuards();

        $this->withToken($mobileToken)
            ->postJson('/api/v1/scanner/pair', ['pairing_token' => $pairing['pairing_token']])
            ->assertGone();
    }

    public function test_laptop_camera_command_is_delivered_once_to_the_authenticated_paired_mobile(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $mobile = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $pairing = $this->actingAs($owner)
            ->postJson('/scanner/pairing')
            ->assertCreated()
            ->json('data');

        $deviceSecret = bin2hex(random_bytes(32));
        ScannerPairingSession::query()
            ->where('session_uuid', $pairing['session_id'])
            ->firstOrFail()
            ->forceFill([
                'device_secret_hash' => hash('sha256', $deviceSecret),
                'paired_at' => now(),
                'last_seen_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();

        $this->actingAs($owner)
            ->postJson('/scanner/'.$pairing['session_id'].'/trigger', ['context' => 'barcode_management'])
            ->assertAccepted();

        $this->actingAs($mobile)
            ->withHeader('X-Scanner-Device-Secret', $deviceSecret)
            ->getJson('/scanner/'.$pairing['session_id'].'/commands')
            ->assertOk()
            ->assertJsonPath('command.type', 'start_camera')
            ->assertJsonPath('command.context', 'barcode_management');

        $this->getJson('/scanner/'.$pairing['session_id'].'/commands')
            ->assertOk()
            ->assertJsonPath('command', null);
    }

    public function test_camera_command_polling_rejects_an_invalid_device_secret(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $mobile = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $pairing = $this->actingAs($owner)->postJson('/scanner/pairing')->assertCreated()->json('data');
        ScannerPairingSession::query()
            ->where('session_uuid', $pairing['session_id'])
            ->firstOrFail()
            ->forceFill([
                'device_secret_hash' => hash('sha256', 'valid-device-secret'),
                'paired_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();

        $this->actingAs($mobile)
            ->withHeader('X-Scanner-Device-Secret', 'wrong-device-secret')
            ->getJson('/scanner/'.$pairing['session_id'].'/commands')
            ->assertForbidden();
    }

    public function test_camera_trigger_rejects_unpaired_sessions_and_unknown_contexts(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $pairing = $this->actingAs($owner)->postJson('/scanner/pairing')->assertCreated()->json('data');

        $this->postJson('/scanner/'.$pairing['session_id'].'/trigger', ['context' => 'sale'])
            ->assertStatus(409);
        $this->postJson('/scanner/'.$pairing['session_id'].'/trigger', ['context' => 'other'])
            ->assertUnprocessable();
    }

    public function test_authenticated_laptop_can_open_scanner_pages_and_poll_before_mobile_pairing(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);

        $this->actingAs($owner);
        $this->get('/scanner/mobile')
            ->assertOk()
            ->assertSee('मोबाइल बारकोड स्कैनर');

        $pairing = $this->postJson('/scanner/pairing')
            ->assertCreated()
            ->json('data');

        $this->get('/scanner')
            ->assertOk()
            ->assertSee('बारकोड स्कैनर जोड़ें');

        $this->getJson('/scanner/'.$pairing['session_id'].'/events?after_id=0')
            ->assertOk()
            ->assertJsonPath('connected', false)
            ->assertJsonPath('data', []);
    }

    public function test_pairing_code_cannot_be_used_by_a_mobile_user_from_another_shop(): void
    {
        $shopA = Shop::factory()->create();
        $shopB = Shop::factory()->create();
        $laptopUser = User::factory()->create(['shop_id' => $shopA->id, 'role' => User::ROLE_OWNER]);
        $otherShopUser = User::factory()->create(['shop_id' => $shopB->id, 'role' => User::ROLE_OWNER]);

        $pairing = $this->actingAs($laptopUser)
            ->postJson('/scanner/pairing')
            ->assertCreated()
            ->json('data');

        $token = $otherShopUser->createToken('scanner-test', ['app'])->plainTextToken;

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->postJson('/api/v1/scanner/pair', ['pairing_token' => $pairing['pairing_token']])
            ->assertGone();
    }

    public function test_paired_session_expiry_is_extended_and_scans_keep_session_active(): void
    {
        $shop = Shop::factory()->create();
        $laptopUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $mobileUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $pairing = $this->actingAs($laptopUser)
            ->postJson('/scanner/pairing')
            ->assertCreated()
            ->json('data');

        $token = $mobileUser->createToken('scanner-test', ['app'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        $paired = $this->withToken($token)
            ->postJson('/api/v1/scanner/pair', ['pairing_token' => $pairing['pairing_token']])
            ->assertCreated()
            ->json('data');

        $session = ScannerPairingSession::query()->where('session_uuid', $paired['session_id'])->firstOrFail();
        $this->assertTrue($session->expires_at->greaterThan(now()->addMinutes(29)));

        $this->withToken($token)
            ->withHeader('X-Scanner-Device-Secret', $paired['device_secret'])
            ->postJson('/api/v1/scanner/'.$paired['session_id'].'/scans', ['barcode' => '987654321012'])
            ->assertAccepted();

        $this->assertTrue($session->fresh()->expires_at->greaterThan(now()->addMinutes(29)));
    }

    public function test_first_login_mobile_token_cannot_pair_a_scanner(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $token = $user->createToken('first-login-test', ['first-login'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/scanner/pair', ['pairing_token' => str_repeat('a', 64)])
            ->assertForbidden();
    }

    public function test_expired_pairing_code_cannot_be_redeemed(): void
    {
        $shop = Shop::factory()->create();
        $laptopUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $mobileUser = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $pairing = $this->actingAs($laptopUser)
            ->postJson('/scanner/pairing')
            ->assertCreated()
            ->json('data');

        ScannerPairingSession::query()
            ->where('session_uuid', $pairing['session_id'])
            ->update(['expires_at' => now()->subSecond()]);

        $token = $mobileUser->createToken('scanner-test', ['app'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/scanner/pair', ['pairing_token' => $pairing['pairing_token']])
            ->assertGone();
    }
}
