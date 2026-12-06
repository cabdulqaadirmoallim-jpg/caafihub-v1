<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceApiTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, ?int $org = null): array
    {
        $email = $role . '-' . bin2hex(random_bytes(5)) . '@test.so';
        DB::table('users')->insert(['org_id' => $org, 'name' => 'Test user', 'email' => $email,
            'password_hash' => Hash::make('correct-horse-1'), 'role' => $role]);
        $token = $this->postJson('/auth/login', ['email' => $email, 'password' => 'correct-horse-1'])
            ->assertStatus(200)->json('token');
        return ['Authorization' => 'Bearer ' . $token];
    }

    private function org(string $type): int
    {
        return DB::table('organizations')->insertGetId(['name' => 'Test ' . $type,
            'org_type' => $type, 'status' => 'verified']);
    }

    private function order(int $buyer, int $seller, string $status = 'delivered', string $method = 'mobile_money'): int
    {
        return DB::table('orders')->insertGetId(self::DELIVERY + ['buyer_org_id' => $buyer,
            'seller_org_id' => $seller, 'status' => $status, 'payment_method' => $method, 'total_cents' => 10000]);
    }

    /** fees locked on the order when it was placed (what OrderService does) */
    private function fees(int $oid, int $commission, int $appFee = 0, string $currency = 'USD'): void
    {
        DB::table('order_fee_breakdowns')->insert(['order_id' => $oid, 'channel' => 'b2c', 'currency' => $currency,
            'subtotal_cents' => 10000, 'commission_cents' => $commission, 'app_fee_cents' => $appFee, 'delivery_fee_cents' => 0,
            'buyer_total_cents' => 10000 + $appFee, 'seller_payout_cents' => 10000 - $commission, 'lines' => '[]']);
    }

    private function payload(string $ref, int $amount = 10000): array
    {
        return ['external_reference' => $ref, 'amount_cents' => $amount, 'currency' => 'USD'];
    }

    public function test_settlement_balances_and_idempotency(): void
    {
        config(['caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $oid = $this->order($buyer, $seller);
        $this->fees($oid, 500);
        $admin = $this->account('admin');
        $party = $this->account('owner', $buyer);
        $sellerUser = $this->account('owner', $seller);
        $other = $this->account('owner', $this->org('customer'));
        $base = "/admin/finance/orders/$oid";
        $this->postJson("$base/payment", $this->payload('PAY-001'), $party)->assertStatus(403);
        $this->postJson("$base/payment", $this->payload('PAY-001'), $admin)->assertStatus(201);
        $this->postJson("$base/payment", $this->payload('PAY-001'), $admin)->assertStatus(200)->assertJsonPath('replayed', true);
        $this->postJson("$base/payment", $this->payload('PAY-002'), $admin)->assertStatus(409);
        $this->postJson("$base/settlement", $this->payload('SET-001', 10000), $admin)->assertStatus(409);
        DB::table('commission_rules')->insert(['scope' => 'default', 'channel' => 'b2c', 'bps' => 700, 'effective_from' => now()->utc(), 'reason' => 'test']); // locked fees stay
        $this->postJson("$base/settlement", $this->payload('SET-001', 9500), $admin)->assertStatus(201)
            ->assertJsonPath('summary.commission_cents', 500)->assertJsonPath('summary.seller_payable_cents', 0);
        $this->postJson("$base/settlement", $this->payload('SET-001', 9500), $admin)->assertStatus(200);
        $this->postJson("$base/refund", $this->payload('REF-001'), $admin)->assertStatus(409);
        $this->getJson("$base/reconciliation", $admin)->assertStatus(200)
            ->assertJsonPath('external_reconciliation', 'not_verified')->assertJsonPath('clearing_balance_cents', 500);
        $buyerView = $this->getJson("/orders/$oid/finance", $party)->assertStatus(200)->assertJsonPath('status', 'settled')->json();
        $this->assertArrayNotHasKey('commission_cents', $buyerView); // the buyer never sees the seller's commission
        $this->getJson("/orders/$oid/finance", $sellerUser)->assertStatus(200)->assertJsonPath('commission_cents', 500);
        $this->getJson("/orders/$oid/finance", $other)->assertStatus(404);
        $this->assertSame(3, DB::table('financial_entries')->count());
    }

    public function test_refund_before_settlement_and_reference_uniqueness(): void
    {
        config(['caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $oid = $this->order($buyer, $seller);
        $oid2 = $this->order($buyer, $seller);
        $this->fees($oid, 500);
        $admin = $this->account('admin');
        $base = "/admin/finance/orders/$oid";
        $this->postJson("$base/refund", $this->payload('REF-001'), $admin)->assertStatus(409);
        $this->postJson("$base/payment", $this->payload('PAY-001'), $admin)->assertStatus(201);
        $this->postJson("/admin/finance/orders/$oid2/payment", $this->payload('PAY-001'), $admin)->assertStatus(409);
        $this->postJson("$base/refund", $this->payload('REF-001', 5000), $admin)->assertStatus(409);
        $this->postJson("$base/refund", $this->payload('REF-001'), $admin)->assertStatus(201)
            ->assertJsonPath('summary.status', 'refunded')->assertJsonPath('summary.seller_payable_cents', 0);
        $this->postJson("$base/settlement", $this->payload('SET-001', 9500), $admin)->assertStatus(409);
        $this->assertSame(2, DB::table('financial_entries')->count());
    }

    public function test_finance_policy_fails_closed_and_excludes_direct_payments(): void
    {
        config(['caafihub.currency' => 'not-a-currency']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $admin = $this->account('admin');
        $oid = $this->order($buyer, $seller);
        $this->postJson("/admin/finance/orders/$oid/payment", $this->payload('PAY-001'), $admin)->assertStatus(503);
        config(['caafihub.currency' => 'USD']);
        $this->fees($oid2 = $this->order($buyer, $seller), 500, 0, 'EUR'); // fees locked in another currency
        $this->postJson("/admin/finance/orders/$oid2/payment", $this->payload('PAY-003'), $admin)->assertStatus(503);
        foreach ([$this->order($buyer, $seller, 'placed'), $this->order($buyer, $seller, 'delivered', 'cod')] as $ineligible) {
            $this->postJson("/admin/finance/orders/$ineligible/payment", $this->payload('PAY-002'), $admin)->assertStatus(409);
        }
        $this->assertSame(0, DB::table('financial_entries')->count());
    }

    public function test_app_fee_is_paid_to_caafihub_and_refunded_with_everything(): void
    {
        config(['caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $admin = $this->account('admin');
        $oid = $this->order($buyer, $seller);
        $this->fees($oid, 500, 20);
        $base = "/admin/finance/orders/$oid";
        $this->postJson("$base/payment", $this->payload('PAY-AF1', 10000), $admin)->assertStatus(409); // goods only: wrong
        $this->postJson("$base/payment", $this->payload('PAY-AF1', 10020), $admin)->assertStatus(201);
        $this->getJson("$base/reconciliation", $admin)->assertJsonPath('expected.settlement_cents', 9500)->assertJsonPath('expected.refund_cents', 10020);
        $this->postJson("$base/settlement", $this->payload('SET-AF1', 9520), $admin)->assertStatus(409);
        $this->postJson("$base/settlement", $this->payload('SET-AF1', 9500), $admin)->assertStatus(201)
            ->assertJsonPath('summary.commission_cents', 500)->assertJsonPath('summary.app_fee_cents', 20)
            ->assertJsonPath('summary.seller_payable_cents', 0)->assertJsonPath('summary.clearing_balance_cents', 520);
        $this->assertSame(['payment', 'commission', 'app_fee', 'settlement'], DB::table('financial_entries')->where('order_id', $oid)->orderBy('id')->pluck('kind')->all());
        $this->assertSame('app_fee_revenue', DB::table('financial_entries')->where('kind', 'app_fee')->value('credit_account'));

        $oid2 = $this->order($buyer, $seller);
        $this->fees($oid2, 500, 20);
        $this->postJson("/admin/finance/orders/$oid2/payment", $this->payload('PAY-AF2', 10020), $admin)->assertStatus(201);
        $this->postJson("/admin/finance/orders/$oid2/refund", $this->payload('REF-AF2', 10020), $admin)->assertStatus(201)
            ->assertJsonPath('summary.status', 'refunded')->assertJsonPath('summary.clearing_balance_cents', 0);
    }

    public function test_orders_from_before_the_fee_engine_have_no_fees(): void
    {
        config(['caafihub.currency' => 'USD']);
        $oid = $this->order($this->org('customer'), $this->org('retailer')); // no locked breakdown
        $admin = $this->account('admin');
        $this->postJson("/admin/finance/orders/$oid/payment", $this->payload('PAY-OLD'), $admin)->assertStatus(201);
        $this->postJson("/admin/finance/orders/$oid/settlement", $this->payload('SET-OLD', 10000), $admin)->assertStatus(201)
            ->assertJsonPath('summary.commission_cents', 0)->assertJsonPath('summary.app_fee_cents', 0);
    }
}
