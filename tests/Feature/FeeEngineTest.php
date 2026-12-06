<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Commission & fee engine: maths, rule priority, exemptions, locking, quote, Super Admin management, revenue. */
class FeeEngineTest extends TestCase
{
    use RefreshDatabase;


    private function account(string $role, ?int $org = null): array
    {
        $email = $role . '-' . bin2hex(random_bytes(5)) . '@test.so';
        DB::table('users')->insert(['org_id' => $org, 'name' => "User $role", 'email' => $email,
            'password_hash' => Hash::make('correct-horse-1'), 'role' => $role]);
        $token = $this->postJson('/auth/login', ['email' => $email, 'password' => 'correct-horse-1'])->assertStatus(200)->json('token');
        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }

    private function org(string $type, ?string $kind = null): int
    {
        return DB::table('organizations')->insertGetId(['name' => "Org $type " . bin2hex(random_bytes(2)), 'org_type' => $type,
            'business_kind' => $kind, 'license_no' => $type === 'customer' ? null : 'L-' . bin2hex(random_bytes(3)), 'status' => 'verified']);
    }

    private function listing(int $seller, int $price, bool $rx = false): int
    {
        $mid = DB::table('medicines')->insertGetId(['name' => 'Med ' . bin2hex(random_bytes(3)), 'strength' => '500mg', 'requires_prescription' => $rx ? 1 : 0]);
        $lid = DB::table('listings')->insertGetId(['medicine_id' => $mid, 'seller_org_id' => $seller, 'unit_price_cents' => $price]);
        DB::table('batches')->insert(['listing_id' => $lid, 'batch_no' => 'B' . $lid, 'expiry_date' => now()->addYears(2)->toDateString(), 'qty_on_hand' => 500]);
        return $lid;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // these tests are about the rates: fees switched on (the Super Admin's explicit activation)
        DB::table('fee_activation')->insert(['active' => true, 'reason' => 'test']);
    }

    /** like the cart: quote first, then order with the confirmed total */
    private function place(array $h, array $items): array
    {
        $its = array_map(fn ($i) => ['listing_id' => $i[0], 'qty' => $i[1]], $items);
        $total = $this->postJson('/checkout/quote', ['items' => $its], $h)->assertStatus(200)->json('buyer_total_cents');
        return $this->postJson('/orders', self::DELIVERY + ['payment_method' => 'cod', 'items' => $its, 'expected_total_cents' => $total], $h)
            ->assertStatus(201)->json();
    }

    private function admin(): array { return $this->account('admin'); }

    public function test_v1_defaults_lock_fees_on_the_order_and_the_buyer_sees_only_the_app_fee(): void
    {
        $pharmacy = $this->org('retailer', 'pharmacy');
        $cust = $this->org('customer');
        $c = $this->account('owner', $cust);
        $p = $this->account('owner', $pharmacy);
        $lid = $this->listing($pharmacy, 1200);

        // quote = what the order will cost: $12 goods + $0.20 app fee
        $q = $this->postJson('/checkout/quote', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $c)->assertStatus(200)->json();
        $this->assertSame(['currency' => 'USD', 'subtotal_cents' => 1200, 'app_fee_cents' => 20, 'delivery_fee_cents' => 0,
            'buyer_total_cents' => 1220, 'app_fee_exemption' => null, 'fees_active' => true], $q);

        $o = $this->place($c, [[$lid, 1]]);
        $this->assertSame(1200, $o['total_cents']);                 // order total stays the goods
        $this->assertSame(1220, $o['fees']['buyer_total_cents']);
        $this->assertArrayNotHasKey('commission_cents', $o['fees']); // buyer view
        $seller = $this->getJson('/orders/' . $o['id'], $p)->assertStatus(200)->json('fees');
        $this->assertSame([60, 1140, 20], [$seller['commission_cents'], $seller['seller_payout_cents'], $seller['app_fee_cents']]); // 5%
        $this->assertSame(1220, $this->getJson('/orders', $c)->json('0.buyer_total_cents'));

        // a later change never touches the placed order
        $this->postJson('/admin/fees/commission', ['scope' => 'default', 'channel' => 'b2c', 'bps' => 900, 'reason' => 'test'], $this->admin())->assertStatus(201);
        $this->assertSame(60, $this->getJson('/orders/' . $o['id'], $p)->json('fees.commission_cents'));
        $this->assertSame(108, $this->getJson('/orders/' . $this->place($c, [[$lid, 1]])['id'], $p)->json('fees.commission_cents'));
    }

    public function test_b2b_channels_and_small_order_exemption(): void
    {
        $wh = $this->org('wholesaler');
        $dist = $this->org('distributor');
        $lid = $this->listing($wh, 10000);
        $pharm = $this->account('owner', $this->org('retailer', 'pharmacy'));
        $clinic = $this->account('owner', $this->org('retailer', 'clinic'));
        $whBuyer = $this->account('owner', $dist);
        $lidDist = $this->listing($dist, 10000);
        $wp = $this->account('owner', $wh);
        $f = fn ($h, $l) => $this->getJson('/orders/' . $this->place($h, [[$l, 1]])['id'], $wp)->json('fees');
        $this->assertSame([200, 0, 'b2b_pharmacy'], [($x = $f($pharm, $lid))['commission_cents'], $x['app_fee_cents'], $x['channel']]);
        $this->assertSame([200, 'b2b_clinic'], [($x = $f($clinic, $lid))['commission_cents'], $x['channel']]);
        // wholesaler buying from a distributor: "other B2B", no rate in the spec -> 0%
        $this->assertSame('b2b_other', $this->getJson('/orders/' . $this->place($wp, [[$lidDist, 1]])['id'], $whBuyer)->json('fees.channel'));

        // customer order under $3: no app fee
        $ph = $this->org('retailer', 'pharmacy');
        $cheap = $this->listing($ph, 250);
        $c = $this->account('owner', $this->org('customer'));
        $q = $this->postJson('/checkout/quote', ['items' => [['listing_id' => $cheap, 'qty' => 1]]], $c)->json();
        $this->assertSame([0, 'small_order', 250], [$q['app_fee_cents'], $q['app_fee_exemption'], $q['buyer_total_cents']]);
        $q = $this->postJson('/checkout/quote', ['items' => [['listing_id' => $cheap, 'qty' => 2]]], $c)->json();
        $this->assertSame([20, 520], [$q['app_fee_cents'], $q['buyer_total_cents']]);
    }

    public function test_priority_seller_then_category_then_default_per_line(): void
    {
        $ph = $this->org('retailer', 'pharmacy');
        $other = $this->org('retailer', 'pharmacy');
        $otc = $this->listing($ph, 1000);
        $rx = $this->listing($ph, 1000, true);
        $a = $this->admin();
        $pharm = $this->account('owner', $this->org('retailer', 'pharmacy'));
        $wh = $this->org('wholesaler');
        $wOtc = $this->listing($wh, 1000);
        $wRx = $this->listing($wh, 1000, true);
        $wp = $this->account('owner', $wh);

        $this->postJson('/admin/fees/commission', ['scope' => 'category', 'channel' => 'b2b_pharmacy', 'category' => 'prescription', 'bps' => 300, 'reason' => 'Rx margin'], $a)->assertStatus(201);
        $fees = $this->getJson('/orders/' . $this->place($pharm, [[$wOtc, 1], [$wRx, 1]])['id'], $wp)->json('fees');
        $this->assertSame(20 + 30, $fees['commission_cents']);      // otc default 2%, prescription 3%

        $this->postJson('/admin/fees/commission', ['scope' => 'seller', 'seller_org_id' => $wh, 'bps' => 100, 'reason' => 'launch partner'], $a)->assertStatus(201);
        $fees = $this->getJson('/orders/' . $this->place($pharm, [[$wOtc, 1], [$wRx, 1]])['id'], $wp)->json('fees');
        $this->assertSame(20, $fees['commission_cents']);           // seller rule wins over both: 1% + 1%

        $this->postJson('/admin/fees/commission', ['scope' => 'seller', 'seller_org_id' => $wh, 'bps' => null, 'reason' => 'partner period ended'], $a)->assertStatus(201);
        $this->assertSame(50, $this->getJson('/orders/' . $this->place($pharm, [[$wOtc, 1], [$wRx, 1]])['id'], $wp)->json('fees.commission_cents'));
        $this->postJson('/admin/fees/commission', ['scope' => 'seller', 'seller_org_id' => $other, 'bps' => null, 'reason' => 'x'], $a)->assertStatus(404);
        $this->postJson('/admin/fees/commission', ['scope' => 'default', 'channel' => 'b2c', 'bps' => null, 'reason' => 'x'], $a)->assertStatus(422);
        unset($otc, $rx);
    }

    public function test_first_order_free_and_rounding_down(): void
    {
        $a = $this->admin();
        $this->postJson('/admin/fees/app-fee', ['channel' => 'b2c', 'enabled' => true, 'fixed_cents' => 25, 'small_order_below_cents' => null,
            'first_order_free' => true, 'reason' => 'welcome offer'], $a)->assertStatus(201);
        $ph = $this->org('retailer', 'pharmacy');
        $lid = $this->listing($ph, 1999);
        $c = $this->account('owner', $this->org('customer'));
        $p = $this->account('owner', $ph);
        $o1 = $this->place($c, [[$lid, 1]]);
        $this->assertSame([0, 'first_order'], [$o1['fees']['app_fee_cents'], $o1['fees']['app_fee_exemption']]);
        $o2 = $this->place($c, [[$lid, 1]]);
        $this->assertSame([25, null], [$o2['fees']['app_fee_cents'], $o2['fees']['app_fee_exemption']]);
        $this->assertSame(99, $this->getJson('/orders/' . $o2['id'], $p)->json('fees.commission_cents')); // 5% of 19.99 = 99.95 -> 99
    }

    public function test_scheduled_changes_cancel_and_audit(): void
    {
        $a = $this->admin();
        $later = now()->addDays(3)->toIso8601String();
        $id = $this->postJson('/admin/fees/commission', ['scope' => 'default', 'channel' => 'b2c', 'bps' => 600, 'effective_from' => $later, 'reason' => 'from next week'], $a)
            ->assertStatus(201)->json('id');
        $idx = $this->getJson('/admin/fees', $a)->assertStatus(200)->json();
        $b2c = collect($idx['commission'])->firstWhere('channel', 'b2c');
        $this->assertSame(500, $b2c['bps']);                                   // still today's rate
        $this->assertSame(600, $idx['scheduled']['commission'][0]['bps']);
        $this->assertSame(20, $idx['platform_fees']['b2c']['fixed_cents']);

        $this->deleteJson("/admin/fees/commission/$id", [], $a)->assertStatus(200);
        $this->assertSame([], $this->getJson('/admin/fees', $a)->json('scheduled.commission'));
        $live = DB::table('commission_rules')->where('scope', 'default')->where('channel', 'b2c')->value('id');
        $this->deleteJson("/admin/fees/commission/$live", [], $a)->assertStatus(409);  // in effect: replace, never delete

        $this->postJson('/admin/fees/commission', ['scope' => 'default', 'channel' => 'b2c', 'bps' => 450, 'reason' => 'market price'], $a)->assertStatus(201);
        $log = $this->getJson('/admin/fees/audit-log', $a)->assertStatus(200)->json();
        $this->assertSame('fees.commission', $log[0]['action']);
        $this->assertSame([500, 450, 'market price'], [$log[0]['details']['old_bps'], $log[0]['details']['new_bps'], $log[0]['details']['reason']]);
        $this->assertSame('fees.cancel_scheduled', $log[1]['action']);
    }

    public function test_validation_and_only_the_super_admin(): void
    {
        $a = $this->admin();
        $ok = ['scope' => 'default', 'channel' => 'b2c', 'bps' => 500, 'reason' => 'x'];
        foreach ([
            ['bps' => 5001], ['bps' => -1], ['bps' => 'five'], ['channel' => 'moon'], ['scope' => 'nope'], ['reason' => ''], ['reason' => str_repeat('x', 501)],
            ['effective_from' => now()->subDay()->toIso8601String()], ['effective_from' => now()->addYears(2)->toIso8601String()], ['effective_from' => 'soon'],
        ] as $bad) {
            $st = $this->postJson('/admin/fees/commission', array_merge($ok, $bad), $a)->status();
            $this->assertContains($st, [400, 422], json_encode($bad)); // refused as invalid input
        }
        $this->postJson('/admin/fees/commission', ['scope' => 'category', 'channel' => 'b2c', 'category' => 'vitamins', 'bps' => 1, 'reason' => 'x'], $a)->assertStatus(422);
        $this->postJson('/admin/fees/commission', ['scope' => 'seller', 'seller_org_id' => $this->org('customer'), 'bps' => 1, 'reason' => 'x'], $a)->assertStatus(404);
        $this->postJson('/admin/fees/app-fee', ['channel' => 'b2c', 'enabled' => true, 'fixed_cents' => 1001, 'reason' => 'x'], $a)->assertStatus(422);
        $this->postJson('/admin/fees/app-fee', ['channel' => 'b2x', 'enabled' => true, 'fixed_cents' => 10, 'reason' => 'x'], $a)->assertStatus(422);

        $ph = $this->org('retailer', 'pharmacy');
        foreach ([$this->account('admin_reviewer'), $this->account('admin_support'), $this->account('owner', $ph), $this->account('owner', $this->org('customer'))] as $h) {
            $this->getJson('/admin/fees', $h)->assertStatus(403);
            $this->postJson('/admin/fees/commission', $ok, $h)->assertStatus(403);
            $this->postJson('/admin/fees/app-fee', ['channel' => 'b2c', 'enabled' => false, 'fixed_cents' => 0, 'reason' => 'x'], $h)->assertStatus(403);
            $this->getJson('/admin/revenue', $h)->assertStatus(403);
            $this->getJson('/admin/fees/audit-log', $h)->assertStatus(403);
            $this->postJson('/admin/fees/preview', ['channel' => 'b2c', 'subtotal_cents' => 1200], $h)->assertStatus(403);
        }
        $this->assertSame(4, DB::table('commission_rules')->count()); // only the V1 defaults
    }

    public function test_preview_and_revenue(): void
    {
        $a = $this->admin();
        $p = $this->postJson('/admin/fees/preview', ['channel' => 'b2c', 'subtotal_cents' => 1200], $a)->assertStatus(200)->json();
        $this->assertSame([60, 20, 1220, 1140, 80], [$p['commission_cents'], $p['app_fee_cents'], $p['buyer_total_cents'], $p['seller_payout_cents'], $p['revenue_cents']]);
        $p = $this->postJson('/admin/fees/preview', ['channel' => 'b2b_clinic', 'subtotal_cents' => 1200], $a)->json();
        $this->assertSame([24, 0, 1200], [$p['commission_cents'], $p['app_fee_cents'], $p['buyer_total_cents']]);

        $ph = $this->org('retailer', 'pharmacy');
        $lid = $this->listing($ph, 1200);
        $c = $this->account('owner', $this->org('customer'));
        $pp = $this->account('owner', $ph);
        $o1 = $this->place($c, [[$lid, 1]]);
        $o2 = $this->place($c, [[$lid, 1]]);
        $o3 = $this->place($c, [[$lid, 1]]);
        foreach (['confirmed', 'shipped'] as $st) $this->postJson("/orders/{$o1['id']}/status", ['status' => $st], $pp)->assertStatus(200);
        $this->postJson("/orders/{$o1['id']}/status", ['status' => 'delivered'], $c)->assertStatus(200);
        $this->postJson("/orders/{$o3['id']}/status", ['status' => 'cancelled'], $c)->assertStatus(200);
        $r = $this->getJson('/admin/revenue?days=30', $a)->assertStatus(200)->json();
        $this->assertSame([2, 120, 40, 160], [$r['totals']['orders'], $r['totals']['commission_cents'], $r['totals']['app_fee_cents'], $r['totals']['revenue_cents']]);
        $this->assertSame(80, $r['earned']['revenue_cents']);           // only the delivered order
        $this->assertSame(80, $r['collection']['to_collect_cents']);    // cash on delivery: the pharmacy holds it
        $this->assertContains($this->getJson('/admin/revenue?days=0', $a)->status(), [400, 422]);
        unset($o2);
    }

    public function test_fees_are_off_until_the_super_admin_switches_them_on(): void
    {
        DB::table('fee_activation')->insert(['active' => false, 'reason' => 'back to the deploy default']);
        $ph = $this->org('retailer', 'pharmacy');
        $lid = $this->listing($ph, 1200);
        $c = $this->account('owner', $this->org('customer'));
        $p = $this->account('owner', $ph);
        $a = $this->admin();

        $q = $this->postJson('/checkout/quote', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $c)->json();
        $this->assertSame([0, 1200, false], [$q['app_fee_cents'], $q['buyer_total_cents'], $q['fees_active']]);
        $o = $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 1]]], $c)->assertStatus(201)->json(); // no fee: no confirmation needed
        $this->assertSame([0, 1200], [$this->getJson('/orders/' . $o['id'], $p)->json('fees.commission_cents'), $o['fees']['buyer_total_cents']]);
        $pv = $this->postJson('/admin/fees/preview', ['channel' => 'b2c', 'subtotal_cents' => 1200], $a)->json();
        $this->assertSame([60, 20, false], [$pv['commission_cents'], $pv['app_fee_cents'], $pv['fees_active']]); // rates ready, not applied
        $this->assertFalse($this->getJson('/admin/fees', $a)->json('activation.active'));

        // explicit approval: the confirmation word and a reason; only the Super Admin
        $this->postJson('/admin/fees/activation', ['active' => true, 'reason' => 'go live'], $a)->assertStatus(422);
        $this->postJson('/admin/fees/activation', ['active' => true, 'confirm' => 'ACTIVATE'], $a)->assertStatus(422);
        $this->postJson('/admin/fees/activation', ['active' => 'yes', 'confirm' => 'ACTIVATE', 'reason' => 'x'], $a)->assertStatus(422);
        foreach ([$this->account('admin_reviewer'), $this->account('admin_support'), $p, $c] as $h) {
            $this->postJson('/admin/fees/activation', ['active' => true, 'confirm' => 'ACTIVATE', 'reason' => 'x'], $h)->assertStatus(403);
        }
        $this->postJson('/admin/fees/activation', ['active' => true, 'confirm' => 'ACTIVATE', 'reason' => 'Owner approved 06 Dec'], $a)->assertStatus(201);
        $this->postJson('/admin/fees/activation', ['active' => true, 'confirm' => 'ACTIVATE', 'reason' => 'again'], $a)->assertStatus(409);
        $this->assertTrue($this->getJson('/admin/fees', $a)->json('activation.active'));
        $this->assertSame(1220, $this->postJson('/checkout/quote', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $c)->json('buyer_total_cents'));
        $this->assertSame(0, $this->getJson('/orders/' . $o['id'], $p)->json('fees.commission_cents')); // earlier order unchanged
        $log = $this->getJson('/admin/fees/audit-log', $a)->json('0');
        $this->assertSame(['fees.activation', false, true, 'Owner approved 06 Dec'], [$log['action'], $log['details']['old'], $log['details']['new'], $log['details']['reason']]);
        $this->postJson('/admin/fees/activation', ['active' => false, 'reason' => 'pause'], $a)->assertStatus(201);
        $this->assertSame(1200, $this->postJson('/checkout/quote', ['items' => [['listing_id' => $lid, 'qty' => 1]]], $c)->json('buyer_total_cents'));
    }

    public function test_the_order_is_refused_if_the_total_is_not_the_one_the_buyer_saw(): void
    {
        $ph = $this->org('retailer', 'pharmacy');
        $lid = $this->listing($ph, 1200);
        $c = $this->account('owner', $this->org('customer'));
        $items = ['items' => [['listing_id' => $lid, 'qty' => 1]]];
        $seen = $this->postJson('/checkout/quote', $items, $c)->json('buyer_total_cents'); // 1220
        $stock = fn () => (int) DB::table('batches')->where('listing_id', $lid)->value('qty_on_hand');
        $before = $stock();

        // the fee changes after the customer saw the total
        $this->postJson('/admin/fees/app-fee', ['channel' => 'b2c', 'enabled' => true, 'fixed_cents' => 50, 'small_order_below_cents' => 300, 'reason' => 'x'], $this->admin())->assertStatus(201);
        $this->postJson('/orders', self::DELIVERY + $items + ['expected_total_cents' => $seen], $c)->assertStatus(409)
            ->assertJsonPath('error', 'The total changed. Check the new total and order again.');
        // with fees on top of the goods, an order without the confirmed total is refused too
        $this->postJson('/orders', self::DELIVERY + $items, $c)->assertStatus(409);
        // the price of the goods changes
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame($before, $stock());                    // nothing reserved
        $new = $this->postJson('/checkout/quote', $items, $c)->json('buyer_total_cents');
        $this->assertSame(1250, $new);
        $this->postJson('/orders', self::DELIVERY + $items + ['expected_total_cents' => $new], $c)->assertStatus(201);
        DB::table('listings')->where('id', $lid)->update(['unit_price_cents' => 1300]);
        $this->postJson('/orders', self::DELIVERY + $items + ['expected_total_cents' => $new], $c)->assertStatus(409);
        $this->assertSame(1, DB::table('orders')->count());
        $this->postJson('/orders', self::DELIVERY + $items + ['expected_total_cents' => 'abc'], $c)->assertStatus(400);
    }
}
