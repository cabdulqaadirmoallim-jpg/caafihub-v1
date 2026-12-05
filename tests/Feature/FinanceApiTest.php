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

    private function payload(string $ref, int $amount = 10000): array
    {
        return ['external_reference' => $ref, 'amount_cents' => $amount, 'currency' => 'USD'];
    }

    public function test_settlement_balances_and_idempotency(): void
    {
        config(['caafihub.finance.commission_bps' => 500, 'caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $oid = $this->order($buyer, $seller);
        $admin = $this->account('admin');
        $party = $this->account('owner', $buyer);
        $other = $this->account('owner', $this->org('customer'));
        $base = "/admin/finance/orders/$oid";
        $this->postJson("$base/payment", $this->payload('PAY-001'), $party)->assertStatus(403);
        $this->postJson("$base/payment", $this->payload('PAY-001'), $admin)->assertStatus(201);
        $this->postJson("$base/payment", $this->payload('PAY-001'), $admin)->assertStatus(200)->assertJsonPath('replayed', true);
        $this->postJson("$base/payment", $this->payload('PAY-002'), $admin)->assertStatus(409);
        $this->postJson("$base/settlement", $this->payload('SET-001', 10000), $admin)->assertStatus(409);
        config(['caafihub.finance.commission_bps' => 700]); // original agreed rate is retained
        $this->postJson("$base/settlement", $this->payload('SET-001', 9500), $admin)->assertStatus(201)
            ->assertJsonPath('summary.commission_cents', 500)->assertJsonPath('summary.seller_payable_cents', 0);
        $this->postJson("$base/settlement", $this->payload('SET-001', 9500), $admin)->assertStatus(200);
        $this->postJson("$base/refund", $this->payload('REF-001'), $admin)->assertStatus(409);
        $this->getJson("$base/reconciliation", $admin)->assertStatus(200)
            ->assertJsonPath('external_reconciliation', 'not_verified')->assertJsonPath('clearing_balance_cents', 500);
        $this->getJson("/orders/$oid/finance", $party)->assertStatus(200)->assertJsonPath('status', 'settled');
        $this->getJson("/orders/$oid/finance", $other)->assertStatus(404);
        $this->assertSame(3, DB::table('financial_entries')->count());
    }

    public function test_refund_before_settlement_and_reference_uniqueness(): void
    {
        config(['caafihub.finance.commission_bps' => 500, 'caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $oid = $this->order($buyer, $seller);
        $oid2 = $this->order($buyer, $seller);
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
        config(['caafihub.finance.commission_bps' => null, 'caafihub.currency' => 'USD']);
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $admin = $this->account('admin');
        $oid = $this->order($buyer, $seller);
        $this->postJson("/admin/finance/orders/$oid/payment", $this->payload('PAY-001'), $admin)->assertStatus(503);
        config(['caafihub.finance.commission_bps' => 500]);
        foreach ([$this->order($buyer, $seller, 'placed'), $this->order($buyer, $seller, 'delivered', 'cod')] as $ineligible) {
            $this->postJson("/admin/finance/orders/$ineligible/payment", $this->payload('PAY-002'), $admin)->assertStatus(409);
        }
        $this->assertSame(0, DB::table('financial_entries')->count());
    }
}
