<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** One chain through all five roles: admin -> wholesaler -> retailer/clinic -> customer. */
class RoleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private function auth(string $email): array
    {
        $r = $this->postJson('/auth/login', ['email' => $email, 'password' => self::PW]);
        $r->assertStatus(200);
        return ['Authorization' => 'Bearer ' . $r->json('token')];
    }

    /** @return array{0:int,1:array} org id and auth headers */
    private function join(string $type, string $email, array $extra = []): array
    {
        $r = $this->postJson('/auth/register', $extra + [
            'org_type' => $type, 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type === 'customer' ? null : "LIC-$email",
        ]);
        $r->assertStatus(201);
        return [(int) $r->json('org_id'), $this->auth($email)];
    }

    public function test_supplier_purchase_policy_cannot_be_overridden_by_trade_map(): void
    {
        foreach (['wholesaler', 'distributor'] as $type) {
            DB::statement('INSERT INTO trade_relationships(seller_type, buyer_type, enabled) VALUES (?,?,1) ON CONFLICT (seller_type, buyer_type) DO UPDATE SET enabled=1', ['manufacturer', $type]);
            $this->assertFalse(\App\Services\Trade::canBuy($type));
            $this->assertFalse(\App\Services\Trade::canTrade('manufacturer', $type));
            $this->assertSame([], \App\Services\Catalog::buyable((object) ['org_type' => $type, 'id' => 0], '1=1', []));
        }
        $this->assertTrue(\App\Services\Trade::policyAllows('wholesaler', 'retailer'));
        $this->assertTrue(\App\Services\Trade::policyAllows('retailer', 'customer'));
    }

    public function test_all_five_roles_work_together(): void
    {
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Admin', 'email' => 'admin@x.so',
            'password_hash' => Hash::make(self::PW), 'role' => 'admin',
        ]);
        $admin = $this->auth('admin@x.so');
        $exp = now()->addDays(300)->toDateString();

        $medId = $this->postJson('/medicines', [
            'name' => 'Paracetamol', 'strength' => '500mg', 'form' => 'tablet', 'requires_prescription' => false,
        ], $admin)->assertStatus(201)->json('id');

        [$whId, $wh]   = $this->join('wholesaler', 'wh@x.so');
        [$clId, $cl]   = $this->join('retailer', 'clinic@x.so', ['business_kind' => 'clinic']);
        [, $cust]      = $this->join('customer', 'cust@x.so');

        // pending business orgs are blocked until admin verifies them
        $this->getJson('/listings', $wh)->assertStatus(403);
        $pending = array_column($this->getJson('/admin/orgs', $admin)->json(), 'id');
        $this->assertContains($whId, $pending);
        $this->assertContains($clId, $pending);
        foreach ([$whId, $clId] as $id) {
            $this->postJson("/admin/orgs/$id/status", ['status' => 'verified'], $admin)->assertStatus(200);
        }

        // wholesaler stocks -> clinic buys
        $wl = $this->postJson('/listings', ['medicine_id' => $medId, 'unit_price_cents' => 50, 'min_order_qty' => 10], $wh)
            ->assertStatus(201)->json('id');
        $this->postJson("/listings/$wl/batches", ['batch_no' => 'W1', 'expiry_date' => $exp, 'qty' => 200], $wh)->assertStatus(201);
        $o1 = $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $wl, 'qty' => 100]]], $cl)->assertStatus(201)->json('id');
        $this->postJson("/orders/$o1/status", ['status' => 'confirmed'], $wh)->assertStatus(200);
        $this->postJson("/orders/$o1/status", ['status' => 'shipped'], $wh)->assertStatus(200);
        $this->postJson("/orders/$o1/status", ['status' => 'delivered'], $cl)->assertStatus(200);

        // clinic resells to the customer; customer cannot buy from the wholesaler
        $cl_l = $this->postJson('/listings', ['medicine_id' => $medId, 'unit_price_cents' => 80, 'min_order_qty' => 1], $cl)
            ->assertStatus(201)->json('id');
        $this->postJson("/listings/$cl_l/batches", ['batch_no' => 'C1', 'expiry_date' => $exp, 'qty' => 100], $cl)->assertStatus(201);
        $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $wl, 'qty' => 10]]], $cust)->assertStatus(403);
        $o2 = $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $cl_l, 'qty' => 3]]], $cust)
            ->assertStatus(201)->json('id');
        $this->postJson("/orders/$o2/status", ['status' => 'confirmed'], $cl)->assertStatus(200);

        // each side sees only its own orders, with the right role
        $this->assertSame(['seller'], array_values(array_unique(array_column($this->getJson('/orders', $wh)->json(), 'my_role'))));
        $this->assertEqualsCanonicalizing(['buyer', 'seller'], array_values(array_unique(array_column($this->getJson('/orders', $cl)->json(), 'my_role'))));
        $this->assertSame(['buyer'], array_values(array_unique(array_column($this->getJson('/orders', $cust)->json(), 'my_role'))));
        $this->getJson("/orders/$o1", $cust)->assertStatus(404);

        // admin controls access: suspending the clinic blocks it immediately
        $this->postJson("/admin/orgs/$clId/status", ['status' => 'suspended', 'reason' => 'Compliance review'], $admin)->assertStatus(200);
        $this->getJson('/my/inventory', $cl)->assertStatus(403);

        // non-admins cannot reach admin endpoints
        $this->getJson('/admin/orgs', $wh)->assertStatus(403);
        $this->getJson('/admin/orgs', $cust)->assertStatus(403);
    }
}
