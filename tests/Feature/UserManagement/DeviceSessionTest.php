<?php

namespace Tests\Feature\UserManagement;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DeviceSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_only_see_their_own_active_sessions(): void
    {
        $shop = Shop::factory()->create();
        $user = $this->userFor($shop, 'device-owner@example.com');
        $otherUser = $this->userFor($shop, 'other-device-owner@example.com');

        $this->createSession('own-browser-session', $user, 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/120.0');
        $this->createSession('other-user-session', $otherUser, 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0');

        $this->actingAs($user)
            ->get(route('devices.index'))
            ->assertOk()
            ->assertSee('Google Chrome')
            ->assertDontSee('Firefox');
    }

    public function test_user_can_revoke_one_of_their_other_sessions(): void
    {
        $shop = Shop::factory()->create();
        $user = $this->userFor($shop, 'revoke-device@example.com');
        $this->createSession('revoke-this-session', $user);

        $this->actingAs($user)
            ->post(route('devices.revoke'), [
                'session' => Crypt::encryptString('revoke-this-session'),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('sessions', ['id' => 'revoke-this-session']);
    }

    public function test_user_cannot_revoke_another_users_session(): void
    {
        $shop = Shop::factory()->create();
        $user = $this->userFor($shop, 'session-owner@example.com');
        $otherUser = $this->userFor($shop, 'session-target@example.com');
        $this->createSession('protected-other-session', $otherUser);

        $this->actingAs($user)
            ->post(route('devices.revoke'), [
                'session' => Crypt::encryptString('protected-other-session'),
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('sessions', ['id' => 'protected-other-session']);
    }

    public function test_user_cannot_revoke_the_current_session_individually(): void
    {
        $shop = Shop::factory()->create();
        $user = $this->userFor($shop, 'current-device@example.com');

        $indexResponse = $this->actingAs($user)->get(route('devices.index'));

        $indexResponse->assertOk();
        $currentSessionId = $this->preserveSessionCookie($indexResponse);

        $this->assertDatabaseHas('sessions', [
            'id' => $currentSessionId,
            'user_id' => $user->getKey(),
        ]);

        $this->actingAs($user)
            ->post(route('devices.revoke'), [
                'session' => Crypt::encryptString($currentSessionId),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('session');

        $this->assertDatabaseHas('sessions', ['id' => $currentSessionId]);
    }

    public function test_revoke_all_other_devices_keeps_the_current_session(): void
    {
        $shop = Shop::factory()->create();
        $user = $this->userFor($shop, 'revoke-others@example.com');

        $indexResponse = $this->actingAs($user)->get(route('devices.index'));

        $indexResponse->assertOk();
        $currentSessionId = $this->preserveSessionCookie($indexResponse);

        $this->assertDatabaseHas('sessions', [
            'id' => $currentSessionId,
            'user_id' => $user->getKey(),
        ]);
        $this->createSession('another-device-session', $user);

        $this->actingAs($user)
            ->post(route('devices.revoke-others'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('sessions', ['id' => $currentSessionId]);
        $this->assertDatabaseMissing('sessions', ['id' => 'another-device-session']);
    }

    private function preserveSessionCookie(TestResponse $response): string
    {
        $cookieName = config('session.cookie');
        $cookie = $response->getCookie($cookieName);

        $this->assertNotNull($cookie, 'The response must issue a session cookie.');

        $sessionId = $cookie->getValue();
        $this->withCookie($cookieName, $sessionId);

        return $sessionId;
    }

    private function userFor(Shop $shop, string $email): User
    {
        return User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => $email,
            'is_active' => true,
        ]);
    }

    private function createSession(string $id, User $user, string $userAgent = 'Test Browser'): void
    {
        DB::table('sessions')->updateOrInsert(
            ['id' => $id],
            [
                'user_id' => $user->id,
                'ip_address' => '192.0.2.25',
                'user_agent' => $userAgent,
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
        );
    }
}
