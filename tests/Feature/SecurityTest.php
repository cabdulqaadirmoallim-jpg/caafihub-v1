<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Security-focused checks: authentication, permissions, stock integrity, cancellations, DB constraints. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private array $admin;
    private int $med;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Admin', 'email' => 'admin@x.so',
            'password_hash' => Hash::make(self::PW), 'role' => 'admin',
        ]);
        $this->admin = $this->auth('admin@x.so');
        $this->med = $this->postJson('/medicines', [
            'name' => 'Paracetamol', 'strength' => '500mg', 'form' => 'tablet', 'requires_prescription' => false,
        ], $this->admin)->json('id');
    }

    private function auth(string $email): array
    {
        $r = $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW]);
        $r->assertStatus(200);
        return ['Authorization' => 'Bearer ' . $r->json('token')];
    }

    private function org(string $type, string $email, bool $verify = true): array
    {
        $r = $this->postJson('/auth/register', [
            'org_type' => $type, 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type === 'customer' ? null : "LIC-$email",
        ]);
        $r->assertStatus(201);
        if ($verify && $type !== 'customer') {
            $this->postJson('/admin/orgs/' . $r->json('org_id') . '/status', ['status' => 'verified'], $this->admin)->assertStatus(200);
        }
        return $this->auth($email);
    }

    private function listing(array $seller, int $qty, int $moq = 1, ?int $med = null): int
    {
        $lid = $this->postJson('/listings', ['medicine_id' => $med ?? $this->med, 'unit_price_cents' => 100, 'min_order_qty' => $moq], $seller)->json('id');
        $this->postJson("/listings/$lid/batches", [
            'batch_no' => 'B' . $lid, 'expiry_date' => now()->addDays(300)->toDateString(), 'qty' => $qty,
        ], $seller)->assertStatus(201);
        return $lid;
    }

    private function onHand(int $lid): int
    {
        return (int) DB::table('batches')->where('listing_id', $lid)->sum('qty_on_hand');
    }

    // ---------- authentication ----------

    public function test_protected_routes_reject_missing_and_malformed_tokens(): void
    {
        foreach (['/me', '/orders', '/listings', '/my/inventory', '/admin/orgs'] as $url) {
            $this->getJson($url)->assertStatus(401);
            $this->getJson($url, ['Authorization' => 'Bearer not.a.jwt'])->assertStatus(401);
            $this->getJson($url, ['Authorization' => 'Basic abc'])->assertStatus(401);
        }
    }

    public function test_forged_expired_and_alg_none_tokens_are_rejected(): void
    {
        $uid = (string) DB::table('users')->where('email', 'admin@x.so')->value('id');
        $secret = config('caafihub.secret');

        $wrongKey = JWT::encode(['sub' => $uid, 'exp' => time() + 600], 'another-secret-of-32-bytes-minimum!!', 'HS256');
        $expired  = JWT::encode(['sub' => $uid, 'exp' => time() - 10], $secret, 'HS256');
        $badSub   = JWT::encode(['sub' => 'abc', 'exp' => time() + 600], $secret, 'HS256');
        $noSub    = JWT::encode(['exp' => time() + 600], $secret, 'HS256');
        $none     = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=') . '.'
                  . rtrim(strtr(base64_encode('{"sub":"' . $uid . '"}'), '+/', '-_'), '=') . '.';
        $ghost    = JWT::encode(['sub' => '999999', 'exp' => time() + 600], $secret, 'HS256');

        foreach ([$wrongKey, $expired, $badSub, $noSub, $none, $ghost] as $t) {
            $this->getJson('/me', ['Authorization' => "Bearer $t"])->assertStatus(401);
        }
        // tampering with a valid token's payload breaks the signature
        $valid = explode('.', substr($this->admin['Authorization'], 7));
        $valid[1] = rtrim(strtr(base64_encode('{"sub":"1","exp":' . (time() + 999999) . '}'), '+/', '-_'), '=');
        $this->getJson('/me', ['Authorization' => 'Bearer ' . implode('.', $valid)])->assertStatus(401);
    }

    public function test_login_does_not_reveal_whether_an_email_exists(): void
    {
        $this->org('customer', 'real@x.so');
        $a = $this->postJson('/auth/login', ['email' => 'real@x.so', 'password' => 'wrong-password-1']);
        $b = $this->postJson('/auth/login', ['email' => 'nobody@x.so', 'password' => 'wrong-password-1']);
        $a->assertStatus(401);
        $b->assertStatus(401);
        $this->assertSame($a->json('error'), $b->json('error'));
        $this->postJson('/auth/login', ['email' => 'real@x.so'])->assertStatus(401);
        $this->postJson('/auth/login', ['email' => ['x'], 'password' => ['y']])->assertStatus(401); // wrong types are refused, never a 500
    }

    public function test_passwords_are_hashed_and_never_returned(): void
    {
        $this->org('customer', 'h@x.so');
        $hash = DB::table('users')->where('email', 'h@x.so')->value('password_hash');
        $this->assertNotSame(self::PW, $hash);
        $this->assertTrue(Hash::check(self::PW, $hash));
        $me = $this->getJson('/me', $this->auth('h@x.so'))->assertStatus(200)->json();
        $this->assertStringNotContainsString('password', json_encode($me));
    }

    public function test_registration_cannot_self_assign_admin_or_verified(): void
    {
        $r = $this->postJson('/auth/register', [
            'org_type' => 'wholesaler', 'org_name' => 'Sneaky', 'name' => 'S', 'email' => 's@x.so',
            'password' => self::PW, 'license_no' => 'L1', 'role' => 'admin', 'status' => 'verified',
        ]);
        $r->assertStatus(201);
        $this->assertSame('owner', DB::table('users')->where('email', 's@x.so')->value('role'));
        $this->assertSame('pending', DB::table('organizations')->where('id', $r->json('org_id'))->value('status'));
        $this->postJson('/auth/register', [
            'org_type' => 'admin', 'org_name' => 'X', 'name' => 'S', 'email' => 'a2@x.so', 'password' => self::PW,
        ])->assertStatus(400);
        $this->postJson('/auth/register', [
            'org_type' => 'customer', 'org_name' => 'Short', 'name' => 'S', 'email' => 'sh@x.so', 'password' => '1234567',
        ])->assertStatus(400);
    }

    // ---------- permissions ----------

    public function test_admin_endpoints_and_medicine_creation_are_admin_only(): void
    {
        $wh = $this->org('wholesaler', 'wh@x.so');
        $cust = $this->org('customer', 'c@x.so');
        foreach ([$wh, $cust] as $h) {
            $this->getJson('/admin/orgs', $h)->assertStatus(403);
            $this->getJson('/admin/trade-relationships', $h)->assertStatus(403);
            $this->postJson('/admin/orgs/1/status', ['status' => 'verified'], $h)->assertStatus(403);
            $this->postJson('/admin/trade-relationships', ['seller_type' => 'wholesaler', 'buyer_type' => 'customer', 'enabled' => true], $h)->assertStatus(403);
            $this->postJson('/medicines', ['name' => 'X', 'strength' => '1', 'form' => 'tablet'], $h)->assertStatus(403);
        }
    }

    public function test_customer_cannot_sell_and_pending_or_suspended_orgs_are_blocked(): void
    {
        $cust = $this->org('customer', 'c@x.so');
        $this->postJson('/listings', ['medicine_id' => $this->med, 'unit_price_cents' => 5], $cust)->assertStatus(403);

        $pending = $this->org('retailer', 'p@x.so', false);
        $this->getJson('/my/inventory', $pending)->assertStatus(403);

        $rt = $this->org('retailer', 'r@x.so');
        $this->getJson('/my/inventory', $rt)->assertStatus(200);
        $id = (int) DB::table('users')->where('email', 'r@x.so')->value('org_id');
        $this->postJson("/admin/orgs/$id/status", ['status' => 'suspended'], $this->admin)->assertStatus(200);
        $this->getJson('/my/inventory', $rt)->assertStatus(403); // old token stops working at once
    }

    public function test_cannot_touch_another_orgs_listing_or_order(): void
    {
        $wh1 = $this->org('wholesaler', 'w1@x.so');
        $wh2 = $this->org('wholesaler', 'w2@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $other = $this->org('retailer', 'o@x.so');
        $lid = $this->listing($wh1, 50);

        $this->postJson("/listings/$lid/batches", ['batch_no' => 'HACK', 'expiry_date' => now()->addDays(300)->toDateString(), 'qty' => 999], $wh2)
            ->assertStatus(404);
        $this->assertSame(50, $this->onHand($lid));

        $oid = $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 5]]], $rt)->json('id');
        $this->getJson("/orders/$oid", $other)->assertStatus(404);
        $this->postJson("/orders/$oid/status", ['status' => 'cancelled'], $other)->assertStatus(404);
        $this->postJson("/orders/$oid/status", ['status' => 'confirmed'], $wh2)->assertStatus(404);
        $this->assertNotContains($oid, array_column($this->getJson('/orders', $other)->json(), 'id'));
    }

    public function test_sql_injection_strings_are_treated_as_data(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $this->listing($wh, 10);
        $r = $this->getJson('/listings?q=' . urlencode("' OR 1=1; DROP TABLE users;--"), $rt);
        $r->assertStatus(200);
        $this->assertSame([], $r->json());
        $this->assertSame(1, DB::table('users')->where('email', 'admin@x.so')->count());
        $this->postJson('/auth/login', ['email' => "admin@x.so' OR '1'='1", 'password' => "' OR '1'='1"])->assertStatus(401);
    }

    // ---------- stock & orders ----------

    public function test_cannot_oversell_and_failed_orders_change_nothing(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $lid = $this->listing($wh, 10);

        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 11]]], $rt)->assertStatus(409);
        $this->assertSame(10, $this->onHand($lid));
        $this->assertSame(0, DB::table('orders')->count());

        // multi-line order where the second line fails -> nothing is deducted (atomic)
        $med2 = $this->postJson('/medicines', ['name' => 'Ibuprofen', 'strength' => '200mg', 'form' => 'tablet', 'requires_prescription' => false], $this->admin)->json('id');
        $lid2 = $this->listing($wh, 1, 1, $med2);
        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 5], ['listing_id' => $lid2, 'qty' => 2]]], $rt)->assertStatus(409);
        $this->assertSame(10, $this->onHand($lid));
        $this->assertSame(0, DB::table('orders')->count());

        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 10]]], $rt)->assertStatus(201);
        $this->assertSame(0, $this->onHand($lid));
        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $rt)->assertStatus(409);
    }

    public function test_invalid_quantities_and_payloads_are_rejected(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $lid = $this->listing($wh, 10, 2);

        foreach ([0, -5, 'x', true, null] as $q) {
            $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => $q]]], $rt)->assertStatus(400);
        }
        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $rt)->assertStatus(400); // below MOQ
        $this->postJson('/orders', ['items' => 'nope'], $rt)->assertStatus(400);
        $this->postJson('/orders', [], $rt)->assertStatus(400);
        $this->assertSame(10, $this->onHand($lid));
        $this->postJson('/listings', ['medicine_id' => $this->med, 'unit_price_cents' => -1], $wh)->assertStatus(400);
        $this->postJson('/listings', ['medicine_id' => $this->med, 'unit_price_cents' => 5, 'min_order_qty' => 0], $wh)->assertStatus(400);
        $this->postJson("/listings/$lid/batches", ['batch_no' => 'N', 'expiry_date' => now()->addDays(300)->toDateString(), 'qty' => -3], $wh)->assertStatus(400);
    }

    public function test_near_expiry_stock_is_not_sold(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $lid = $this->postJson('/listings', ['medicine_id' => $this->med, 'unit_price_cents' => 100], $wh)->json('id');
        $this->postJson("/listings/$lid/batches", ['batch_no' => 'OLD', 'expiry_date' => now()->addDays(10)->toDateString(), 'qty' => 50], $wh)->assertStatus(201);
        $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $rt)->assertStatus(409);
        $this->assertSame(50, $this->onHand($lid));
    }

    // ---------- cancellations ----------

    public function test_cancel_restocks_once_and_only_in_allowed_states(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $lid = $this->listing($wh, 20);

        $oid = $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 8]]], $rt)->json('id');
        $this->assertSame(12, $this->onHand($lid));
        $this->postJson("/orders/$oid/status", ['status' => 'cancelled'], $rt)->assertStatus(200);
        $this->assertSame(20, $this->onHand($lid));
        // double cancel / further transitions on a cancelled order are refused and do not restock twice
        $this->postJson("/orders/$oid/status", ['status' => 'cancelled'], $rt)->assertStatus(409);
        $this->postJson("/orders/$oid/status", ['status' => 'cancelled'], $wh)->assertStatus(409);
        $this->postJson("/orders/$oid/status", ['status' => 'confirmed'], $wh)->assertStatus(409);
        $this->assertSame(20, $this->onHand($lid));

        // seller may cancel a confirmed order; nobody may cancel once shipped
        $o2 = $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 5]]], $rt)->json('id');
        $this->postJson("/orders/$o2/status", ['status' => 'confirmed'], $wh)->assertStatus(200);
        $this->postJson("/orders/$o2/status", ['status' => 'cancelled'], $wh)->assertStatus(200);
        $this->assertSame(20, $this->onHand($lid));

        $o3 = $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 5]]], $rt)->json('id');
        $this->postJson("/orders/$o3/status", ['status' => 'confirmed'], $wh)->assertStatus(200);
        $this->postJson("/orders/$o3/status", ['status' => 'shipped'], $wh)->assertStatus(200);
        $this->postJson("/orders/$o3/status", ['status' => 'cancelled'], $rt)->assertStatus(409);
        $this->postJson("/orders/$o3/status", ['status' => 'cancelled'], $wh)->assertStatus(409);
        $this->assertSame(15, $this->onHand($lid));
    }

    public function test_status_machine_rejects_skips_and_garbage(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $rt = $this->org('retailer', 'r@x.so');
        $lid = $this->listing($wh, 20);
        $oid = $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $rt)->json('id');

        $this->postJson("/orders/$oid/status", ['status' => 'shipped'], $wh)->assertStatus(409);   // skip
        $this->postJson("/orders/$oid/status", ['status' => 'delivered'], $rt)->assertStatus(409);  // skip
        $this->postJson("/orders/$oid/status", ['status' => 'confirmed'], $rt)->assertStatus(403);  // buyer can't confirm
        foreach ([null, 'bogus', ['x'], 5] as $bad) {
            $this->postJson("/orders/$oid/status", ['status' => $bad], $wh)->assertStatus(409);
        }
        $this->assertSame('placed', DB::table('orders')->where('id', $oid)->value('status'));
    }

    // ---------- database ----------

    public function test_database_constraints_hold_even_when_the_api_is_bypassed(): void
    {
        $oid = DB::table('organizations')->insertGetId(['name' => 'Valid', 'org_type' => 'wholesaler', 'status' => 'verified']);
        $good = ['seller_org_id' => $oid, 'medicine_id' => $this->med, 'unit_price_cents' => 5, 'min_order_qty' => 1];
        $bad = [
            ['organizations', ['name' => 'x', 'org_type' => 'alien', 'status' => 'pending']],
            ['organizations', ['name' => 'x', 'org_type' => 'customer', 'status' => 'hacked']],
            ['users', ['org_id' => null, 'name' => 'x', 'email' => 'y@x.so', 'password_hash' => 'h', 'role' => 'root']],
            ['listings', array_merge($good, ['unit_price_cents' => 0])],
            ['listings', array_merge($good, ['min_order_qty' => 0])],
            ['listings', array_merge($good, ['seller_org_id' => 999999])], // foreign key
        ];
        foreach ($bad as $i => [$table, $row]) {
            try {
                // savepoint: a failed statement would otherwise abort the whole test transaction on PostgreSQL
                DB::transaction(fn () => DB::table($table)->insert($row));
                $this->fail("Row $i was accepted by $table: a constraint is missing");
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
        DB::table('listings')->insert($good); // the valid row is accepted, so the failures above were the constraints
        $this->assertSame(1, DB::table('listings')->where('seller_org_id', $oid)->count());
    }

    public function test_batch_stock_cannot_go_negative(): void
    {
        $wh = $this->org('wholesaler', 'w@x.so');
        $lid = $this->listing($wh, 5);
        $this->expectException(QueryException::class);
        DB::table('batches')->where('listing_id', $lid)->update(['qty_on_hand' => -1]);
    }

    public function test_duplicate_email_registration_is_refused(): void
    {
        $this->org('customer', 'dup@x.so');
        $this->postJson('/auth/register', [
            'org_type' => 'customer', 'org_name' => 'Dup', 'name' => 'D', 'email' => 'DUP@x.so', 'password' => self::PW,
        ])->assertStatus(409);
    }

    public function test_database_is_postgresql(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame(1, (int) DB::selectOne('SELECT 1 AS ok')->ok);
    }
    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/login', [
                'email' => 'unknown@x.so',
                'password' => 'incorrect-password',
            ])->assertStatus(401);
        }

        $this->postJson('/auth/login', [
            'email' => 'unknown@x.so',
            'password' => 'incorrect-password',
        ])->assertStatus(429);
    }

}
