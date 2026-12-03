<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_pages_and_api_send_a_self_only_csp_and_hardening_headers(): void
    {
        foreach (['/login', '/meta/org-types'] as $url) {
            $r = $this->get($url);
            $csp = $r->headers->get('Content-Security-Policy');
            $this->assertNotNull($csp, "no CSP on $url");
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringNotContainsString('cdn.', $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }
}
