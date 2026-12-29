<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_shop_login_response_includes_security_headers_and_nonce_based_report_only_csp(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $policy = $response->headers->get('Content-Security-Policy-Report-Only');

        $this->assertIsString($policy);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertNull($response->headers->get('Content-Security-Policy'));
    }

    public function test_api_responses_also_include_shop_app_security_headers(): void
    {
        $response = $this->getJson('/api/v1/user');

        $response->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->assertIsString($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_platform_admin_keeps_its_existing_enforced_csp_policy(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();

        $policy = $response->headers->get('Content-Security-Policy');

        $this->assertIsString($policy);
        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }
}
