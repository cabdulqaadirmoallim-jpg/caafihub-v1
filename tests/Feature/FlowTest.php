<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** 1:1 port of tests/test_flow.py. Needs a PostgreSQL test database (see phpunit.xml notes in README). */
class FlowTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private array $admin;
    private array $meds;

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

    private function days(int $n): string
    {
        return now()->startOfDay()->addDays($n)->toDateString();
    }

    /** @return array{email:string,h:array} logged-in actor */
    private function actor(string $email): array
    {
        $r = $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW]);
        $r->assertStatus(200);
        return ['email' => $email, 'h' => ['Authorization' => 'Bearer ' . $r->json('token')]];
    }

    private function aget(array $a, string $url): TestResponse
    {
        return $this->getJson($url, $a['h']);
    }

    private function apost(array $a, string $url, array $data): TestResponse
    {
        return $this->postJson($url, $data, $a['h']);
    }

    private function makeOrg(string $type, string $name, bool $verify = true): array
    {
        $email = strtolower(str_replace(' ', '', $name)) . '@x.so';
        $r = $this->postJson('/auth/register', [
            'org_type' => $type, 'org_name' => $name, 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type !== 'customer' ? "LIC-$name" : null,
        ]);
        $r->assertStatus(201);
        if ($verify && $type !== 'customer') {
            $this->apost($this->admin, '/admin/orgs/' . $r->json('org_id') . '/status', ['status' => 'verified'])
                ->assertStatus(200);
        }
        return $this->actor($email);
    }

    private function meds(): array
    {
        $out = [];
        foreach ([['para', 'Paracetamol', false], ['amox', 'Amoxicillin', true]] as [$key, $name, $rx]) {
            $r = $this->apost($this->admin, '/medicines', [
                'name' => $name, 'strength' => '500mg', 'form' => 'tablet', 'requires_prescription' => $rx,
            ]);
            $r->assertStatus(201);
            $out[$key] = $r->json('id');
        }
        return $out;
    }

    private function stock(array $seller, int $medId, int $price = 100, int $moq = 1, array $batches = []): int
    {
        $lid = $this->apost($seller, '/listings', [
            'medicine_id' => $medId, 'unit_price_cents' => $price, 'min_order_qty' => $moq,
        ])->json('id');
        foreach ($batches as [$no, $exp, $qty]) {
            $this->apost($seller, "/listings/$lid/batches", ['batch_no' => $no, 'expiry_date' => $exp, 'qty' => $qty])
                ->assertStatus(201);
        }
        return $lid;
    }

    // ---------- tests ----------

    public function test_full_b2b_flow_with_fefo(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH One');
        $rt = $this->makeOrg('retailer', 'Pharma One');
        $lid = $this->stock($wh, $m['para'], 50, 10, [['LATE', $this->days(400), 100], ['EARLY', $this->days(90), 60]]);

        $found = $this->aget($rt, '/listings?q=para')->json();
        $this->assertCount(1, $found);
        $this->assertSame(160, $found[0]['available']);

        $r = $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 100]]]);
        $r->assertStatus(201);
        $order = $r->json();
        $this->assertSame(5000, $order['total_cents']);
        // FEFO: earliest expiry batch consumed first (60), remainder (40) from the later one
        $this->assertSame([['EARLY', 60], ['LATE', 40]],
            array_map(fn ($i) => [$i['batch_no'], $i['qty']], $order['items']));
        $this->assertSame(60, $this->aget($rt, '/listings?q=para')->json()[0]['available']);

        $oid = $order['id'];
        $this->apost($rt, "/orders/$oid/status", ['status' => 'confirmed'])->assertStatus(403);
        $this->apost($wh, "/orders/$oid/status", ['status' => 'confirmed'])->assertStatus(200);
        $this->apost($wh, "/orders/$oid/status", ['status' => 'shipped'])->assertStatus(200);
        $this->apost($wh, "/orders/$oid/status", ['status' => 'delivered'])->assertStatus(403);
        $this->apost($rt, "/orders/$oid/status", ['status' => 'delivered'])->assertStatus(200);
        $this->apost($rt, "/orders/$oid/status", ['status' => 'cancelled'])->assertStatus(409);
        $roles = array_unique(array_column($this->aget($wh, '/orders')->json(), 'my_role'));
        $this->assertSame(['seller'], array_values($roles));
    }

    public function test_unverified_org_blocked(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Pending', false);
        $this->apost($wh, '/listings', ['medicine_id' => $m['para'], 'unit_price_cents' => 5])->assertStatus(403);
        $this->aget($wh, '/listings')->assertStatus(403);
    }

    public function test_full_supply_chain_and_admin_can_switch_a_link_off(): void
    {
        $m = $this->meds();
        $mfr = $this->makeOrg('manufacturer', 'Maker One');
        $dist = $this->makeOrg('distributor', 'Dist One');
        $wh = $this->makeOrg('wholesaler', 'WH Two');
        $rt = $this->makeOrg('retailer', 'Pharma Chain');
        $cust = $this->makeOrg('customer', 'Hodan');

        // manufacturer -> distributor -> wholesaler -> pharmacy -> customer, one batch-tracked product all the way
        $l1 = $this->stock($mfr, $m['para'], 20, 100, [['M1', $this->days(700), 10000]]);
        $this->apost($dist, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l1, 'qty' => 1000]]])->assertStatus(201);
        $this->apost($wh, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l1, 'qty' => 500]]])->assertStatus(201); // manufacturer -> wholesaler too
        $l2 = $this->stock($dist, $m['para'], 30, 50, [['M1', $this->days(700), 1000]]);
        $this->apost($wh, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l2, 'qty' => 200]]])->assertStatus(201);
        $l3 = $this->stock($wh, $m['para'], 45, 10, [['M1', $this->days(700), 700]]);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l3, 'qty' => 20]]])->assertStatus(201);
        $l4 = $this->stock($rt, $m['para'], 80, 1, [['M1', $this->days(700), 20]]);
        $this->apost($cust, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l4, 'qty' => 2]]])->assertStatus(201);

        // no skipping or reversing the chain
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l1, 'qty' => 100]]])->assertStatus(403);   // pharmacy cannot buy from manufacturer
        $this->apost($cust, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l3, 'qty' => 10]]])->assertStatus(403);  // customer cannot buy from wholesaler
        $this->apost($mfr, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l2, 'qty' => 50]]])->assertStatus(403);   // manufacturer does not buy
        $this->apost($dist, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l3, 'qty' => 10]]])->assertStatus(403);  // distributor cannot buy from wholesaler

        // a link is data, not code: the admin can still switch it off
        $this->assertCount(2, $this->aget($wh, '/listings')->json()); // manufacturer + distributor offers
        $this->apost($this->admin, '/admin/trade-relationships',
            ['seller_type' => 'distributor', 'buyer_type' => 'wholesaler', 'enabled' => false])->assertStatus(200);
        $this->assertSame(['Maker One'], array_column($this->aget($wh, '/listings')->json(), 'seller_name'));
        $this->apost($wh, '/orders', self::DELIVERY + ['items' => [['listing_id' => $l2, 'qty' => 50]]])->assertStatus(403);
    }

    public function test_order_again_uses_todays_stock_and_prices(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Again');
        $rt = $this->makeOrg('retailer', 'Pharma Again');
        $other = $this->makeOrg('retailer', 'Pharma Other');
        $lp = $this->stock($wh, $m['para'], 50, 10, [['P1', $this->days(400), 100]]);
        $la = $this->stock($wh, $m['amox'], 70, 5, [['A1', $this->days(400), 30]]);
        $oid = $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lp, 'qty' => 40], ['listing_id' => $la, 'qty' => 20]]])
            ->assertStatus(201)->json('id');

        // since then: paracetamol got dearer and is down to 25 units; amoxicillin sold out
        DB::table('listings')->where('id', $lp)->update(['unit_price_cents' => 55]);
        DB::table('batches')->where('listing_id', $lp)->update(['qty_on_hand' => 25]);
        DB::table('batches')->where('listing_id', $la)->update(['qty_on_hand' => 0]);

        $r = $this->aget($rt, "/orders/$oid/reorder")->assertStatus(200)->json();
        $this->assertCount(1, $r['items']);
        $this->assertSame($lp, $r['items'][0]['id']);
        $this->assertSame(25, $r['items'][0]['qty']);              // capped at today's stock
        $this->assertSame(55, $r['items'][0]['unit_price_cents']); // today's price
        $this->assertSame(['Amoxicillin'], $r['unavailable']);

        // only the buyer can do this
        $this->aget($wh, "/orders/$oid/reorder")->assertStatus(404);
        $this->aget($other, "/orders/$oid/reorder")->assertStatus(404);
        $this->aget($rt, '/orders/999999/reorder')->assertStatus(404);
    }

    public function test_wholesaler_cannot_sell_to_customer_and_customer_cannot_list(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Three');
        $cust = $this->makeOrg('customer', 'Ali');
        $lid = $this->stock($wh, $m['para'], 100, 1, [['B1', $this->days(300), 50]]);
        $this->apost($cust, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 1]]])->assertStatus(403);
        $this->apost($cust, '/listings', ['medicine_id' => $m['para'], 'unit_price_cents' => 5])->assertStatus(403);
    }

    public function test_customer_buys_otc_not_rx_from_retailer(): void
    {
        $m = $this->meds();
        $rt = $this->makeOrg('retailer', 'Pharma Two');
        $cust = $this->makeOrg('customer', 'Hodan');
        $otc = $this->stock($rt, $m['para'], 100, 1, [['B1', $this->days(300), 20]]);
        $rx = $this->stock($rt, $m['amox'], 100, 1, [['B2', $this->days(300), 20]]);
        $this->apost($cust, '/orders', self::DELIVERY + ['items' => [['listing_id' => $otc, 'qty' => 2]]])->assertStatus(201);
        $r = $this->apost($cust, '/orders', self::DELIVERY + ['items' => [['listing_id' => $rx, 'qty' => 1]]]);
        $r->assertStatus(403);
        $this->assertStringContainsString('prescription', $r->json('error'));
    }

    public function test_stock_expiry_and_atomicity(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Four');
        $rt = $this->makeOrg('retailer', 'Pharma Three');
        $lid = $this->stock($wh, $m['para'], 100, 1, [['NEAR', $this->days(10), 1000], ['OK', $this->days(200), 5]]);
        // near-expiry batch (<30 days) is not sellable; only 5 are available
        $this->assertSame(5, $this->aget($rt, '/listings')->json()[0]['available']);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 6]]])->assertStatus(409);
        $inv = $this->aget($wh, '/my/inventory')->json();
        $byBatch = array_column($inv, 'qty_on_hand', 'batch_no');
        ksort($byBatch);
        $this->assertSame(['NEAR' => 1000, 'OK' => 5], $byBatch);
        $this->assertSame('tablet', $inv[0]['form']); // the UI draws the pack from the dosage form
        $this->apost($wh, "/listings/$lid/batches", ['batch_no' => 'OLD', 'expiry_date' => $this->days(-1), 'qty' => 1])
            ->assertStatus(400);
    }

    public function test_moq_and_cancel_restocks(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Five');
        $rt = $this->makeOrg('retailer', 'Pharma Four');
        $lid = $this->stock($wh, $m['para'], 100, 10, [['B1', $this->days(200), 50]]);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 5]]])->assertStatus(400);
        $oid = $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 30]]])->json('id');
        $this->assertSame(20, $this->aget($wh, '/my/inventory')->json()[0]['qty_on_hand']);
        $this->apost($wh, "/orders/$oid/status", ['status' => 'cancelled'])->assertStatus(200);
        $this->assertSame(50, $this->aget($wh, '/my/inventory')->json()[0]['qty_on_hand']);
    }

    public function test_order_privacy_and_validation(): void
    {
        $m = $this->meds();
        $wh = $this->makeOrg('wholesaler', 'WH Six');
        $rt = $this->makeOrg('retailer', 'Pharma Five');
        $other = $this->makeOrg('retailer', 'Pharma Six');
        $lid = $this->stock($wh, $m['para'], 100, 1, [['B1', $this->days(200), 50]]);
        $oid = $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 1]]])->json('id');
        $this->aget($other, "/orders/$oid")->assertStatus(404);
        $this->aget($rt, "/orders/$oid")->assertStatus(200);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 'x']]])->assertStatus(400);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => []])->assertStatus(400);
        $this->apost($rt, '/orders', self::DELIVERY + ['items' => [['listing_id' => 9999, 'qty' => 1]]])->assertStatus(404);
        $this->getJson('/orders')->assertStatus(401);
    }

    public function test_registration_rules(): void
    {
        $base = ['org_name' => 'X', 'name' => 'N', 'email' => 'a@b.so', 'password' => self::PW];
        $this->postJson('/auth/register', $base + ['org_type' => 'hospital', 'license_no' => 'L'])->assertStatus(400);
        $this->postJson('/auth/register', $base + ['org_type' => 'manufacturer'])->assertStatus(400)
            ->assertJsonPath('error', 'license_no is required for businesses');
        $this->postJson('/auth/register', $base + ['org_type' => 'retailer'])->assertStatus(400);
        $this->postJson('/auth/register', ['password' => 'short', 'org_type' => 'customer'] + $base)->assertStatus(400);
        $this->postJson('/auth/register', $base + ['org_type' => 'customer'])->assertStatus(201);
        $this->postJson('/auth/register', $base + ['org_type' => 'customer'])->assertStatus(409);
    }

    // hashlib.scrypt(b"correct-horse-1", salt=00112233..ff, n=2**14, r=8, p=1) — generated by Python
    private const LEGACY_HASH = '00112233445566778899aabbccddeeff:9a8714f196534af2d5630990f5805adca1440bc7ccd7ee07f9fe3c73db4049e01aa605adf104423ead49cd6113cc45a52ffe9e837c2c4e7399ad675c04be7a67';

    public function test_legacy_flask_scrypt_password_is_accepted_and_upgraded(): void
    {
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Legacy', 'email' => 'legacy@x.so',
            'password_hash' => self::LEGACY_HASH, 'role' => 'admin',
        ]);

        $this->postJson('/auth/login', ['email' => 'legacy@x.so', 'password' => 'wrong-password'])->assertStatus(401);
        $this->assertSame(self::LEGACY_HASH, DB::table('users')->where('email', 'legacy@x.so')->value('password_hash'));

        $this->postJson('/auth/login', ['email' => 'legacy@x.so', 'password' => self::PW])
            ->assertStatus(200)->assertJsonStructure(['token', 'refresh_token', 'expires_in']);

        // moved to Supabase Auth with the same password; the local hash is gone
        $row = DB::table('users')->where('email', 'legacy@x.so')->first();
        $this->assertNull($row->password_hash);
        $this->assertSame($row->supabase_uid, $this->supabase->idFor('legacy@x.so'));
        $this->assertSame(self::PW, $this->supabase->users[$row->supabase_uid]['password']);
        $this->postJson('/auth/login', ['email' => 'legacy@x.so', 'password' => self::PW])->assertStatus(200);
        $this->postJson('/auth/login', ['email' => 'legacy@x.so', 'password' => 'wrong-password'])->assertStatus(401);
    }

    public function test_second_customer_without_licence_can_register(): void
    {
        // Regression for the prototype: str(None) stored the literal "None" as licence number,
        // so a 2nd customer sending license_no:null collided on UNIQUE(license_no).
        foreach (['c1@x.so', 'c2@x.so'] as $email) {
            $this->postJson('/auth/register', [
                'org_type' => 'customer', 'org_name' => 'C', 'name' => 'N', 'email' => $email,
                'password' => self::PW, 'license_no' => null,
            ])->assertStatus(201);
        }
    }
}
