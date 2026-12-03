<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Ecosystem features: business locations and finding sellers near you. */
class EcosystemTest extends TestCase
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
        $this->admin = $this->login('admin@x.so');
    }

    private function login(string $email): array
    {
        return ['Authorization' => 'Bearer ' . $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW])
            ->assertStatus(200)->json('token')];
    }

    /** @return array{h: array, id: int} */
    private function org(string $type, string $email, array $extra = []): array
    {
        $r = $this->postJson('/auth/register', $extra + [
            'org_type' => $type, 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email, 'password' => self::PW,
            'license_no' => $type === 'customer' ? null : "LIC-$email",
        ])->assertStatus(201);
        if ($type !== 'customer') {
            $this->postJson('/admin/orgs/' . $r->json('org_id') . '/status', ['status' => 'verified'], $this->admin)->assertStatus(200);
        }
        return ['h' => $this->login($email), 'id' => $r->json('org_id')];
    }

    private function sell(array $seller, int $medId, int $qty = 50): int
    {
        $lid = $this->postJson('/listings', ['medicine_id' => $medId, 'unit_price_cents' => 100, 'min_order_qty' => 1], $seller['h'])
            ->assertStatus(201)->json('id');
        $this->postJson("/listings/$lid/batches", [
            'batch_no' => "B$lid", 'expiry_date' => now()->addDays(400)->toDateString(), 'qty' => $qty,
        ], $seller['h'])->assertStatus(201);
        return $lid;
    }

    private function med(string $name): int
    {
        return $this->postJson('/medicines', ['name' => $name, 'strength' => '500mg', 'form' => 'tablet', 'requires_prescription' => false], $this->admin)
            ->assertStatus(201)->json('id');
    }

    public function test_businesses_register_with_a_location(): void
    {
        $p = $this->org('retailer', 'p@x.so', ['city' => '  Mogadishu ', 'district' => 'Hodan   Area']);
        $org = $this->getJson('/me', $p['h'])->json('org');
        $this->assertSame('Mogadishu', $org['city']);
        $this->assertSame('Hodan Area', $org['district']);   // spaces collapsed

        $this->org('customer', 'c@x.so');                      // location is optional
        foreach ([['city' => 'M'], ['district' => str_repeat('x', 61)]] as $bad) {
            $this->postJson('/auth/register', $bad + [
                'org_type' => 'retailer', 'org_name' => 'Bad', 'name' => 'N', 'email' => 'bad' . md5(json_encode($bad)) . '@x.so',
                'password' => self::PW, 'license_no' => 'L-' . md5(json_encode($bad)),
            ])->assertStatus(400);
        }
    }

    public function test_a_business_can_set_its_location_later(): void
    {
        $w = $this->org('wholesaler', 'w@x.so');
        $this->assertNull($this->getJson('/me', $w['h'])->json('org.district'));

        $this->postJson('/me/location', ['city' => 'Hargeisa'], $w['h'])->assertStatus(400)
            ->assertJsonPath('error', 'city and district must be 2-60 characters');
        $this->postJson('/me/location', ['city' => 'Hargeisa', 'district' => 'Jigjiga Yar'], $w['h'])->assertStatus(200)
            ->assertExactJson(['city' => 'Hargeisa', 'district' => 'Jigjiga Yar']);
        $this->assertSame('Jigjiga Yar', $this->getJson('/me', $w['h'])->json('org.district'));

        $this->postJson('/me/location', ['city' => 'X1', 'district' => 'Y1'], $this->admin)->assertStatus(403);
        $this->postJson('/me/location', ['city' => 'X1', 'district' => 'Y1'])->assertStatus(401);
    }

    public function test_customers_find_pharmacies_by_area(): void
    {
        $para = $this->med('Paracetamol');
        $hodan = $this->org('retailer', 'hodan@x.so', ['city' => 'Mogadishu', 'district' => 'Hodan']);
        $wadajir = $this->org('retailer', 'wadajir@x.so', ['city' => 'Mogadishu', 'district' => 'Wadajir']);
        $hargeisa = $this->org('retailer', 'hg@x.so', ['city' => 'Hargeisa', 'district' => 'Ga\'an Libah']);
        foreach ([$hodan, $wadajir, $hargeisa] as $p) {
            $this->sell($p, $para);
        }
        $cust = $this->org('customer', 'c@x.so');

        $sellers = fn (string $area) => array_column(
            $this->getJson('/listings?q=para&area=' . rawurlencode($area), $cust['h'])->assertStatus(200)->json(), 'seller_name');

        $this->assertCount(3, $sellers(''));
        $this->assertSame(['Org hodan@x.so'], $sellers('hodan'));                    // district, any case
        $this->assertEqualsCanonicalizing(['Org hodan@x.so', 'Org wadajir@x.so'], $sellers('Mogadishu')); // city
        $this->assertSame(['Org hg@x.so'], $sellers("ga'an"));
        $this->assertSame([], $sellers('%'));                                         // wildcards are literal

        $row = $this->getJson('/listings?area=Wadajir', $cust['h'])->json()[0];
        $this->assertSame('Wadajir', $row['seller_district']);
        $this->assertSame('Mogadishu', $row['seller_city']);
    }

    // ---------- business credit ----------

    private function buy(array $buyer, int $lid, int $qty, string $pay = 'cod'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => $qty]], 'payment_method' => $pay], $buyer['h']);
    }

    public function test_credit_lets_trusted_businesses_pay_later_up_to_a_limit(): void
    {
        $para = $this->med('Paracetamol');
        $w = $this->org('wholesaler', 'w@x.so');
        $p = $this->org('retailer', 'p@x.so');
        $lid = $this->sell($w, $para, 500);                 // 1.00 each

        $this->buy($p, $lid, 10, 'credit')->assertStatus(403)->assertJsonPath('error', 'no credit line with this seller');
        $this->buy($p, $lid, 10)->assertStatus(201);         // cash first: now they have traded

        $this->assertSame([$p['id']], array_column($this->getJson('/credit', $w['h'])->json('candidates'), 'id'));
        $this->postJson('/credit', ['buyer_org_id' => $p['id'], 'limit_cents' => 5000, 'terms_days' => 30], $w['h'])->assertStatus(200);
        $this->assertSame([], $this->getJson('/credit', $w['h'])->json('candidates'));

        $mine = $this->getJson('/credit', $p['h'])->json('received.0');
        $this->assertSame([5000, 0, 5000, 30], [$mine['limit_cents'], $mine['owed_cents'], $mine['available_cents'], $mine['terms_days']]);

        $o1 = $this->buy($p, $lid, 30, 'credit')->assertStatus(201)->json();
        $this->assertSame('credit', $o1['payment_method']);
        $this->assertSame(now()->startOfDay()->addDays(30)->toDateString(), $o1['due_date']);
        $this->assertNull($o1['paid_at']);
        $this->buy($p, $lid, 30, 'credit')->assertStatus(409)->assertJsonPath('error', 'credit limit exceeded'); // 3000 + 3000 > 5000
        $o2 = $this->buy($p, $lid, 20, 'credit')->assertStatus(201)->json('id');                                // exactly the limit
        $this->assertSame([5000, 0], [$this->getJson('/credit', $p['h'])->json('received.0.owed_cents'),
                                      $this->getJson('/credit', $p['h'])->json('received.0.available_cents')]);

        // the seller records payment; nobody else can
        $this->postJson("/orders/{$o1['id']}/paid", [], $p['h'])->assertStatus(403);
        $this->postJson("/orders/{$o1['id']}/paid", [], $w['h'])->assertStatus(200)->assertJsonPath('id', $o1['id']);
        $this->assertNotNull($this->getJson("/orders/{$o1['id']}", $p['h'])->json('paid_at'));
        $this->postJson("/orders/{$o1['id']}/paid", [], $w['h'])->assertStatus(409)->assertJsonPath('error', 'order is already paid');
        $this->postJson("/orders/{$o1['id']}/status", ['status' => 'cancelled'], $p['h'])->assertStatus(409)
            ->assertJsonPath('error', 'a paid order cannot be cancelled');
        $this->assertSame(2000, $this->getJson('/credit', $p['h'])->json('received.0.owed_cents'));

        // a cancelled credit order frees the credit and cannot be marked paid
        $this->postJson("/orders/$o2/status", ['status' => 'cancelled'], $p['h'])->assertStatus(200);
        $this->assertSame(0, $this->getJson('/credit', $p['h'])->json('received.0.owed_cents'));
        $this->postJson("/orders/$o2/paid", [], $w['h'])->assertStatus(409);

        // cash orders cannot be marked paid this way
        $cash = $this->buy($p, $lid, 1)->json('id');
        $this->postJson("/orders/$cash/paid", [], $w['h'])->assertStatus(400)->assertJsonPath('error', 'only credit orders can be marked paid');

        // an overdue bill blocks new credit (cash still works)
        $o3 = $this->buy($p, $lid, 10, 'credit')->assertStatus(201)->json('id');
        DB::table('orders')->where('id', $o3)->update(['due_date' => now()->subDay()->toDateString()]);
        $this->buy($p, $lid, 1, 'credit')->assertStatus(409)->assertJsonPath('error', 'you have overdue credit with this seller');
        $this->assertSame(1000, $this->getJson('/credit', $w['h'])->json('given.0.overdue_cents'));
        $this->buy($p, $lid, 1)->assertStatus(201);
        $this->postJson("/orders/$o3/paid", [], $w['h'])->assertStatus(200);
        $this->buy($p, $lid, 1, 'credit')->assertStatus(201);

        // paused credit
        $this->postJson('/credit', ['buyer_org_id' => $p['id'], 'limit_cents' => 5000, 'terms_days' => 30, 'active' => false], $w['h'])->assertStatus(200);
        $this->assertSame(0, $this->getJson('/credit', $p['h'])->json('received.0.available_cents'));
        $this->buy($p, $lid, 1, 'credit')->assertStatus(403);
    }

    public function test_credit_rules(): void
    {
        $para = $this->med('Paracetamol');
        $w = $this->org('wholesaler', 'w@x.so');
        $p = $this->org('retailer', 'p@x.so');
        $c = $this->org('customer', 'c@x.so');
        $pending = $this->postJson('/auth/register', [
            'org_type' => 'retailer', 'org_name' => 'Pending', 'name' => 'N', 'email' => 'pend@x.so', 'password' => self::PW, 'license_no' => 'LP',
        ])->json('org_id');
        $give = fn (array $who, array $body) => $this->postJson('/credit', $body + ['buyer_org_id' => $p['id'], 'limit_cents' => 1000, 'terms_days' => 30], $who['h']);

        $give($w, ['buyer_org_id' => $c['id']])->assertStatus(403);        // customers never get credit
        $give($w, ['buyer_org_id' => $w['id']])->assertStatus(404);        // not yourself
        $give($w, ['buyer_org_id' => 999999])->assertStatus(404);
        $give($w, ['buyer_org_id' => $pending])->assertStatus(404);        // unverified business
        $give($p, ['buyer_org_id' => $w['id']])->assertStatus(403);        // a pharmacy does not sell to wholesalers
        $give($w, ['terms_days' => 5])->assertStatus(400)->assertJsonPath('error', 'terms_days must be between 7 and 120');
        $give($w, ['terms_days' => 121])->assertStatus(400);
        $give($w, ['limit_cents' => 0])->assertStatus(400);
        $give($w, ['limit_cents' => 'lots'])->assertStatus(400);
        $give($w, ['limit_cents' => 100_000_000_01])->assertStatus(400)->assertJsonPath('error', 'limit_cents is too large');
        $give($w, [])->assertStatus(200);
        $give($w, ['limit_cents' => 2500, 'terms_days' => 60])->assertStatus(200); // update, not a second line
        $this->assertSame(1, DB::table('credit_lines')->count());
        $this->assertSame(2500, $this->getJson('/credit', $p['h'])->json('received.0.limit_cents'));

        // customers cannot pay later, even from a pharmacy that has credit elsewhere
        $plid = $this->sell($p, $para, 20);
        $this->buy($c, $plid, 1, 'credit')->assertStatus(403)->assertJsonPath('error', 'only businesses can buy on credit');
        $this->buy($c, $plid, 1, 'bitcoin')->assertStatus(400);
        $this->getJson('/credit')->assertStatus(401);
    }

    // ---------- delivery tracking ----------

    public function test_orders_track_each_step_and_the_driver(): void
    {
        $para = $this->med('Paracetamol');
        $w = $this->org('wholesaler', 'w@x.so');
        $p = $this->org('retailer', 'p@x.so');
        $other = $this->org('retailer', 'o@x.so');
        $lid = $this->sell($w, $para, 100);
        $oid = $this->buy($p, $lid, 5)->assertStatus(201)->json('id');

        $kinds = fn (array $who) => array_column($this->getJson("/orders/$oid", $who['h'])->json('events'), 'kind');
        $this->assertSame(['placed'], $kinds($p));

        $driver = fn (array $who, array $body) => $this->postJson("/orders/$oid/driver", $body + ['driver_name' => 'Cali Axmed', 'driver_phone' => '+252 61 555 0101'], $who['h']);
        $driver($p, [])->assertStatus(403);                               // only the seller
        $driver($other, [])->assertStatus(404);                           // not a party
        $driver($w, ['driver_name' => 'C'])->assertStatus(400)->assertJsonPath('error', 'driver_name is required (2-60 characters)');
        $driver($w, ['driver_phone' => '12'])->assertStatus(400)->assertJsonPath('error', 'driver_phone must be a valid phone number');
        $driver($w, ['driver_name' => '  Cali   Axmed '])->assertStatus(200)->assertJsonPath('driver_name', 'Cali Axmed');

        $this->postJson("/orders/$oid/status", ['status' => 'confirmed'], $w['h'])->assertStatus(200);
        $this->postJson("/orders/$oid/status", ['status' => 'shipped'], $w['h'])->assertStatus(200);
        $driver($w, ['driver_name' => 'Xasan Nuur'])->assertStatus(200);  // can change while on the way

        $seen = $this->getJson("/orders/$oid", $p['h'])->assertStatus(200)->json();   // the buyer sees who is coming
        $this->assertSame(['Xasan Nuur', '+252 61 555 0101'], [$seen['driver_name'], $seen['driver_phone']]);
        $this->assertSame(['placed', 'driver', 'confirmed', 'shipped', 'driver'], array_column($seen['events'], 'kind'));
        $this->assertSame('Xasan Nuur · +252 61 555 0101', $seen['events'][4]['note']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $seen['events'][0]['created_at']);

        $this->postJson("/orders/$oid/status", ['status' => 'delivered'], $p['h'])->assertStatus(200);
        $this->assertSame('delivered', $kinds($w)[5]);
        $driver($w, [])->assertStatus(409)->assertJsonPath('error', 'this order is closed');

        // a cancel is logged with the side that cancelled
        $o2 = $this->buy($p, $lid, 1)->json('id');
        $this->postJson("/orders/$o2/status", ['status' => 'cancelled'], $p['h'])->assertStatus(200);
        $this->assertSame($p['id'], DB::table('order_events')->where(['order_id' => $o2, 'kind' => 'cancelled'])->value('actor_org_id'));
    }
}
