<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Audit fixes: login/sign-up rate limits, delivery details on orders, admin audit log, safe search. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Admin', 'email' => 'admin@x.so',
            'password_hash' => Hash::make(self::PW), 'role' => 'admin',
        ]);
        $this->admin = $this->actor('admin@x.so');
    }

    // ---------- helpers ----------

    private function actor(string $email): array
    {
        $r = $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW]);
        $r->assertStatus(200);
        return ['Authorization' => 'Bearer ' . $r->json('token')];
    }

    private function makeOrg(string $type, string $name): array
    {
        $email = strtolower(str_replace(' ', '', $name)) . '@x.so';
        $r = $this->postJson('/auth/register', [
            'org_type' => $type, 'org_name' => $name, 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type !== 'customer' ? "LIC-$name" : null,
        ])->assertStatus(201);
        if ($type !== 'customer') {
            $this->postJson('/admin/orgs/' . $r->json('org_id') . '/status', ['status' => 'verified'], $this->admin)
                ->assertStatus(200);
        }
        return ['h' => $this->actor($email), 'org_id' => $r->json('org_id')];
    }

    private function med(string $name): int
    {
        return $this->postJson('/medicines', [
            'name' => $name, 'strength' => '500mg', 'form' => 'tablet', 'requires_prescription' => false,
        ], $this->admin)->assertStatus(201)->json('id');
    }

    private function listing(array $seller, int $medId, int $qty): int
    {
        $lid = $this->postJson('/listings', ['medicine_id' => $medId, 'unit_price_cents' => 100, 'min_order_qty' => 1], $seller['h'])
            ->assertStatus(201)->json('id');
        if ($qty > 0) {
            $this->postJson("/listings/$lid/batches", [
                'batch_no' => "B$lid", 'expiry_date' => now()->addDays(400)->toDateString(), 'qty' => $qty,
            ], $seller['h'])->assertStatus(201);
        }
        return $lid;
    }

    private function order(array $buyer, int $lid, array $extra): TestResponse
    {
        return $this->postJson('/orders', ['items' => [['listing_id' => $lid, 'qty' => 1]]] + $extra, $buyer['h']);
    }

    // ---------- rate limits ----------

    public function test_login_is_rate_limited_per_email(): void
    {
        config(['caafihub.rate_limits.login_per_email' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/auth/login', ['email' => 'victim@x.so', 'password' => 'wrong-guess'])->assertStatus(401);
        }
        $r = $this->postJson('/auth/login', ['email' => 'victim@x.so', 'password' => 'wrong-guess']);
        $r->assertStatus(429)->assertExactJson(['error' => 'Too many attempts. Try again later.']);
        $this->assertNotNull($r->headers->get('Retry-After'));

        // same email in different case/spacing shares the counter
        $this->postJson('/auth/login', ['email' => ' VICTIM@x.so ', 'password' => self::PW])->assertStatus(429);
        // another account is unaffected
        $this->postJson('/auth/login', ['email' => 'admin@x.so', 'password' => self::PW])->assertStatus(200);
    }

    public function test_login_is_rate_limited_per_ip(): void
    {
        config(['caafihub.rate_limits.login_per_ip' => 3]); // setUp's admin login already used 1 of the 3
        $this->postJson('/auth/login', ['email' => 'a@x.so', 'password' => 'nope-nope'])->assertStatus(401);
        $this->postJson('/auth/login', ['email' => 'b@x.so', 'password' => 'nope-nope'])->assertStatus(401);
        $this->postJson('/auth/login', ['email' => 'c@x.so', 'password' => 'nope-nope'])->assertStatus(429);
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        config(['caafihub.rate_limits.register_per_ip' => 2]);
        foreach (['one', 'two'] as $n) {
            $this->postJson('/auth/register', [
                'org_type' => 'customer', 'org_name' => $n, 'name' => $n, 'email' => "$n@x.so", 'password' => self::PW,
            ])->assertStatus(201);
        }
        $this->postJson('/auth/register', [
            'org_type' => 'customer', 'org_name' => 'three', 'name' => 'three', 'email' => 'three@x.so', 'password' => self::PW,
        ])->assertStatus(429)->assertJsonPath('error', 'Too many attempts. Try again later.');
    }

    // ---------- delivery details ----------

    public function test_orders_require_valid_delivery_details_and_both_sides_see_them(): void
    {
        $wh = $this->makeOrg('wholesaler', 'WH Deliver');
        $rt = $this->makeOrg('retailer', 'Pharma Deliver');
        $lid = $this->listing($wh, $this->med('Paracetamol'), 50);

        $this->order($rt, $lid, [])->assertStatus(400)
            ->assertJsonPath('error', 'delivery_address is required (5-300 characters)');
        $this->order($rt, $lid, ['delivery_address' => 'abc', 'delivery_phone' => '+252 61 234 5678'])->assertStatus(400);
        $this->order($rt, $lid, ['delivery_address' => str_repeat('x', 301), 'delivery_phone' => '+252 61 234 5678'])->assertStatus(400);
        foreach (['', '12345', '061-ABC-5678', '+252  61 234', '1234567890123456', '<script>'] as $bad) {
            $this->order($rt, $lid, ['delivery_address' => 'Hodan district', 'delivery_phone' => $bad])
                ->assertStatus(400)->assertJsonPath('error', 'delivery_phone must be a valid phone number');
        }
        $this->order($rt, $lid, ['delivery_address' => 'Hodan district', 'delivery_phone' => ['x']])->assertStatus(400);

        $oid = $this->order($rt, $lid, ['delivery_address' => '  Hodan district, near KM4  ', 'delivery_phone' => '0612345678'])
            ->assertStatus(201)->json('id');
        foreach ([$rt, $wh] as $side) {
            $o = $this->getJson("/orders/$oid", $side['h'])->assertStatus(200);
            $o->assertJsonPath('delivery_address', 'Hodan district, near KM4');
            $o->assertJsonPath('delivery_phone', '0612345678');
        }
        $this->assertSame(49, (int) DB::table('batches')->where('listing_id', $lid)->value('qty_on_hand'));
    }

    // ---------- admin audit log ----------

    public function test_admin_actions_are_recorded_in_the_audit_log(): void
    {
        $wh = $this->makeOrg('wholesaler', 'WH Audit');       // registers + verify (org.status)
        $this->med('Ibuprofen');                                  // medicine.create
        $this->postJson('/admin/orgs/' . $wh['org_id'] . '/status', ['status' => 'suspended', 'reason' => 'Compliance review'], $this->admin)->assertStatus(200);
        $this->postJson('/admin/trade-relationships',
            ['seller_type' => 'wholesaler', 'buyer_type' => 'customer', 'enabled' => true], $this->admin)->assertStatus(200);

        $log = $this->getJson('/admin/audit-log', $this->admin)->assertStatus(200)->json();
        $this->assertSame(['trade.set', 'org.status', 'medicine.create', 'org.status'], array_column($log, 'action'));
        $this->assertSame('admin@x.so', $log[0]['admin_email']);
        $this->assertSame('wholesaler>customer', $log[0]['target_id']);
        $this->assertSame(true, $log[0]['details']['to']);
        $this->assertEquals(['from' => 'verified', 'to' => 'suspended', 'reason' => 'Compliance review'], $log[1]['details']); // jsonb reorders keys
        $this->assertEquals(['from' => 'pending', 'to' => 'verified'], $log[3]['details']);
        $this->assertSame('Ibuprofen', $log[2]['details']['name']);

        // a failed change writes nothing
        $this->postJson('/admin/orgs/999999/status', ['status' => 'verified'], $this->admin)->assertStatus(404);
        $this->assertCount(4, $this->getJson('/admin/audit-log', $this->admin)->json());

        // only admins can read it
        $this->getJson('/admin/audit-log', $wh['h'])->assertStatus(403);
        $this->getJson('/admin/audit-log')->assertStatus(401);
    }

    // ---------- search ----------

    public function test_search_treats_wildcards_literally_and_hides_out_of_stock(): void
    {
        $wh = $this->makeOrg('wholesaler', 'WH Search');
        $rt = $this->makeOrg('retailer', 'Pharma Search');
        $this->listing($wh, $this->med('Paracetamol'), 10);
        $this->listing($wh, $this->med('Vitamin C 100%'), 10);
        $this->listing($wh, $this->med('Amoxicillin'), 0);    // no stock

        $names = fn (string $q) => array_column($this->getJson('/listings?q=' . rawurlencode($q), $rt['h'])->json(), 'name');
        $this->assertSame(['Paracetamol', 'Vitamin C 100%'], $names(''));
        $this->assertSame(['Vitamin C 100%'], $names('%'));
        $this->assertSame([], $names('_'));
        $this->assertSame([], $names('\\'));
        $this->assertSame(['Paracetamol'], $names('aceta'));
        $this->assertSame([], $names('amox'));                 // exists, but out of stock

        $this->assertSame(['Vitamin C 100%'], array_column($this->getJson('/medicines?q=' . rawurlencode('%'))->json(), 'name'));
    }
}
