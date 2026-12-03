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
}
