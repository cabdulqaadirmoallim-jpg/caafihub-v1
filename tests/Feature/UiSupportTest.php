<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Backend support for the UIs (clinic profile, capabilities, meta + admin reads) and the page shells. */
class UiSupportTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private function login(string $email): array
    {
        $r = $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW]);
        $r->assertStatus(200);
        return ['Authorization' => 'Bearer ' . $r->json('token')];
    }

    private function admin(): array
    {
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Admin', 'email' => 'admin@x.so',
            'password_hash' => Hash::make(self::PW), 'role' => 'admin',
        ]);
        return $this->login('admin@x.so');
    }

    private function register(string $type, string $email, array $extra = []): array
    {
        $r = $this->postJson('/auth/register', $extra + [
            'org_type' => $type, 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type === 'customer' ? null : "LIC-$email",
        ]);
        $r->assertStatus(201);
        return [$r->json('org_id'), $this->login($email)];
    }

    // ---------- meta ----------

    public function test_org_types_are_public_and_follow_the_trade_map(): void
    {
        $r = $this->getJson('/meta/org-types')->assertStatus(200);
        $types = $r->json('org_types');
        $this->assertEqualsCanonicalizing(['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'], $types);
        $this->assertSame(['pharmacy', 'clinic'], $r->json('business_kinds'));

        // switching off every manufacturer link closes manufacturer sign-up: data change, not code change
        $h = $this->admin();
        foreach (['distributor', 'wholesaler'] as $buyer) {
            $this->postJson('/admin/trade-relationships',
                ['seller_type' => 'manufacturer', 'buyer_type' => $buyer, 'enabled' => false], $h)->assertStatus(200);
        }
        $this->assertNotContains('manufacturer', $this->getJson('/meta/org-types')->json('org_types'));
    }

    // ---------- clinic = retailer with a profile label ----------

    public function test_clinic_is_a_retailer_with_the_same_rules(): void
    {
        [$orgId, $h] = $this->register('retailer', 'clinic@x.so', ['business_kind' => 'clinic']);
        $me = $this->getJson('/me', $h)->assertStatus(200)->json();
        $this->assertSame('retailer', $me['org']['org_type']);   // trade rules key off org_type only
        $this->assertSame('clinic', $me['org']['business_kind']);
        $this->assertSame('pending', $me['org']['status']);       // businesses are still verified by an admin
        $this->assertTrue($me['capabilities']['can_buy']);        // wholesaler/distributor -> retailer
        $this->assertTrue($me['capabilities']['can_sell']);       // retailer -> customer (unchanged V1 rule)
    }

    public function test_business_kind_defaults_and_validation(): void
    {
        [, $h] = $this->register('retailer', 'ph@x.so');
        $this->assertSame('pharmacy', $this->getJson('/me', $h)->json('org.business_kind'));

        $this->postJson('/auth/register', [
            'org_type' => 'retailer', 'org_name' => 'X', 'name' => 'N', 'email' => 'bad@x.so',
            'password' => self::PW, 'license_no' => 'L1', 'business_kind' => 'hospital',
        ])->assertStatus(400)->assertJson(['error' => 'business_kind must be pharmacy or clinic']);

        // ignored for other types
        [, $wh] = $this->register('wholesaler', 'wh@x.so', ['business_kind' => 'clinic']);
        $this->assertNull($this->getJson('/me', $wh)->json('org.business_kind'));
    }

    // ---------- capabilities ----------

    public function test_capabilities_follow_the_trade_map(): void
    {
        [, $cust] = $this->register('customer', 'c@x.so');
        [, $wh] = $this->register('wholesaler', 'w@x.so');
        $this->assertEquals(['can_sell' => false, 'can_buy' => true], $this->getJson('/me', $cust)->json('capabilities'));
        // wholesalers buy from distributors and manufacturers => the supplier UI shows its Buy tab
        $this->assertEquals(['can_sell' => true, 'can_buy' => true], $this->getJson('/me', $wh)->json('capabilities'));
        [, $mfr] = $this->register('manufacturer', 'm@x.so');
        $this->assertEquals(['can_sell' => true, 'can_buy' => false], $this->getJson('/me', $mfr)->json('capabilities'));

        // switching both supplier links off removes the wholesaler's Buy tab
        $h = $this->admin();
        foreach (['distributor', 'manufacturer'] as $seller) {
            $this->postJson('/admin/trade-relationships',
                ['seller_type' => $seller, 'buyer_type' => 'wholesaler', 'enabled' => false], $h)->assertStatus(200);
        }
        $this->assertFalse($this->getJson('/me', $wh)->json('capabilities.can_buy'));

        $this->assertEquals(['can_sell' => false, 'can_buy' => false],
            $this->getJson('/me', $h)->json('capabilities')); // admin has no organization
    }

    // ---------- admin read ----------

    public function test_admin_can_list_trade_relationships_others_cannot(): void
    {
        $h = $this->admin();
        $rows = $this->getJson('/admin/trade-relationships', $h)->assertStatus(200)->json();
        $this->assertCount(6, $rows);
        $map = [];
        foreach ($rows as $r) {
            $map["{$r['seller_type']}>{$r['buyer_type']}"] = $r['enabled'];
        }
        $this->assertSame(1, $map['wholesaler>retailer']);
        $this->assertSame(1, $map['manufacturer>wholesaler']);
        $this->assertSame(1, $map['manufacturer>distributor']);
        $this->assertSame(1, $map['distributor>wholesaler']);

        [, $cust] = $this->register('customer', 'c2@x.so');
        $this->getJson('/admin/trade-relationships', $cust)->assertStatus(403);
        $this->getJson('/admin/trade-relationships')->assertStatus(401);
    }

    // ---------- page shells ----------

    public function test_pages_render_and_load_the_ui_assets(): void
    {
        foreach (['/', '/login', '/register', '/customer', '/retailer', '/clinic', '/wholesaler', '/admin'] as $url) {
            $res = $this->get($url)->assertStatus(200);
            $res->assertSee('/assets/js/core.js', false);
            $res->assertSee('/assets/css/app.css', false);
        }
        $this->get('/admin')->assertSee("dash('/admin'", false);
        $this->get('/clinic')->assertSee("dash('/clinic'", false);
        $this->get('/login')->assertSee('loginForm()', false);
        $this->get('/register')->assertSee('registerWizard()', false);
    }

    public function test_api_and_pages_do_not_collide(): void
    {
        $this->getJson('/orders')->assertStatus(401);           // API path, JSON
        $this->get('/admin')->assertStatus(200);                 // page path, no token needed (the shell redirects itself)
        $this->getJson('/admin/orgs')->assertStatus(401);       // API path under the same prefix
    }
}
