<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role, ?int $orgId = null): array
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'org_id' => $orgId, 'name' => 'Test', 'email' => "$id@example.test",
            'supabase_uid' => $id, 'role' => $role,
        ]);

        return ['Authorization' => 'Bearer ' . $this->supabase->token($id)];
    }

    private function org(string $type, string $status = 'verified', ?string $kind = null): int
    {
        return DB::table('organizations')->insertGetId([
            'name' => "Synthetic $type", 'org_type' => $type, 'status' => $status, 'business_kind' => $kind,
        ]);
    }

    private function order(int $buyer, int $seller, array $extra = []): int
    {
        return DB::table('orders')->insertGetId($extra + [
            'buyer_org_id' => $buyer, 'seller_org_id' => $seller,
            'total_cents' => 1500, 'created_at' => now('UTC'),
            'delivery_address' => 'Synthetic address', 'delivery_phone' => '0612345678',
            'driver_phone' => '0612345678',
        ]);
    }

    public function test_console_provisions_scoped_platform_accounts(): void
    {
        foreach (['reviewer', 'support'] as $role) {
            $email = "$role@example.test";
            $this->artisan('caafihub:create-admin', ['email' => $email, '--role' => $role])
                ->expectsQuestion('Password (min 8)', 'test-passphrase-42')
                ->expectsQuestion('Repeat password', 'test-passphrase-42')
                ->assertSuccessful();
            $this->assertDatabaseHas('users', ['email' => $email, 'role' => "admin_$role", 'org_id' => null]);
            $session = $this->postJson('/auth/login', ['email' => $email, 'password' => 'test-passphrase-42'])->assertOk();
            $this->getJson('/me', ['Authorization' => 'Bearer ' . $session->json('token')])
                ->assertOk()->assertJsonPath('user.role', "admin_$role")->assertJsonPath('org', null);
        }
    }

    public function test_platform_orders_are_paginated_filtered_and_private(): void
    {
        $this->freezeTime();
        $buyer = $this->org('customer');
        $seller = $this->org('retailer');
        $stuck = $this->order($buyer, $seller, ['created_at' => now('UTC')->subHours(25)]);
        $delivered = $this->order($buyer, $seller, ['status' => 'delivered', 'created_at' => now('UTC')->subDays(2)]);
        $this->order($this->org('retailer', kind: 'clinic'), $seller);
        $super = $this->actor('admin');
        $support = $this->actor('admin_support');
        $reviewer = $this->actor('admin_reviewer');
        $member = $this->actor('owner', $buyer);

        $this->getJson('/admin/orders')->assertUnauthorized();
        $this->getJson('/admin/orders', $member)->assertForbidden();
        $this->getJson('/admin/orders', $reviewer)->assertForbidden();
        $this->getJson('/admin/orders?per_page=101', $super)->assertUnprocessable();
        $this->getJson('/admin/orders?status=nope', $super)->assertUnprocessable();

        $first = $this->getJson('/admin/orders?per_page=1', $super)->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotNull($first->json('next_page_url'));
        $this->getJson('/admin/orders?per_page=1&page=2', $super)->assertOk()->assertJsonPath('data.0.id', $delivered);
        $row = $this->getJson("/admin/orders?stuck=1&buyer_org_id=$buyer", $super)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $stuck)
            ->assertJsonPath('data.0.stuck', 1)->assertJsonPath('data.0.buyer_name', null)->json('data.0');
        foreach (['delivery_address', 'delivery_phone', 'driver_phone'] as $field) {
            $this->assertArrayNotHasKey($field, $row);
        }
        $supportRow = $this->getJson('/admin/orders?status=placed&stuck=1', $support)->assertOk()
            ->assertJsonPath('data.0.id', $stuck)->json('data.0');
        foreach (['delivery_address', 'buyer_name', 'seller_name', 'total_cents', 'payment_method'] as $field) {
            $this->assertArrayNotHasKey($field, $supportRow);
        }
    }

    public function test_risks_include_open_credit_and_expiring_stock_only_as_defined(): void
    {
        $this->freezeTime();
        $sw = $this->org('wholesaler');
        $rb = $this->org('retailer');
        $otherBuyer = $this->org('retailer');
        $super = $this->actor('admin');
        $support = $this->actor('admin_support');
        $reviewer = $this->actor('admin_reviewer');
        $member = $this->actor('owner', $rb);

        foreach ([$rb, $otherBuyer] as $buyer) {
            DB::table('credit_lines')->insert(['seller_org_id' => $sw, 'buyer_org_id' => $buyer,
                'limit_cents' => 5000, 'terms_days' => 14, 'active' => $buyer === $rb ? 0 : 1]);
        }
        $overdue = ['payment_method' => 'credit', 'due_date' => now()->subDay()->toDateString()];
        $this->order($rb, $sw, $overdue);
        $this->order($rb, $sw, $overdue + ['status' => 'cancelled']);
        $this->order($rb, $sw, $overdue + ['paid_at' => now()]);
        $this->order($rb, $sw, ['payment_method' => 'credit', 'due_date' => now()->toDateString()]);
        $this->order($rb, $sw);
        $this->order($otherBuyer, $sw, ['payment_method' => 'credit', 'due_date' => now()->toDateString(), 'total_cents' => 5000]);

        $medicine = DB::table('medicines')->insertGetId(['name' => 'Synthetic batch medicine']);
        $listing = DB::table('listings')->insertGetId(['seller_org_id' => $sw, 'medicine_id' => $medicine,
            'unit_price_cents' => 500, 'active' => 0]);
        foreach ([[-1, 2], [0, 4], [30, 3], [31, 10], [-2, 0]] as [$days, $qty]) {
            DB::table('batches')->insert(['listing_id' => $listing, 'batch_no' => "B$days",
                'expiry_date' => now()->addDays($days)->toDateString(), 'qty_on_hand' => $qty]);
        }

        foreach (['/admin/risks/credit', '/admin/risks/expiry'] as $url) {
            $this->getJson($url)->assertUnauthorized();
            foreach ([$support, $reviewer, $member] as $headers) {
                $this->getJson($url, $headers)->assertForbidden();
            }
        }

        $this->getJson('/admin/risks/credit', $super)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.buyer_org_id', $rb)->assertJsonPath('data.0.owed_cents', 3000)
            ->assertJsonPath('data.0.overdue_cents', 1500)->assertJsonPath('data.0.available_cents', 0)
            ->assertJsonPath('data.1.buyer_org_id', $otherBuyer)->assertJsonPath('data.1.overdue_cents', 0);
        $this->getJson('/admin/risks/expiry', $super)->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.risk', 'expired')->assertJsonPath('data.0.listing_active', 0)
            ->assertJsonPath('data.1.risk', 'expiring')->assertJsonPath('data.2.batch_no', 'B30');
        $this->getJson('/admin/risks/expiry?days=181', $super)->assertUnprocessable();
    }

    public function test_super_records_suspension_reason_and_reviewer_can_only_approve_pending_businesses(): void
    {
        $pending = $this->org('retailer', 'pending');
        $customer = $this->org('customer', 'pending');
        $member = $this->actor('owner', $pending);
        $super = $this->actor('admin');
        $reviewer = $this->actor('admin_reviewer');
        $support = $this->actor('admin_support');

        $this->getJson('/admin/orgs', $support)->assertForbidden();
        $this->getJson('/admin/orgs', $reviewer)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $pending);
        $this->getJson('/admin/orgs?status=suspended', $reviewer)->assertForbidden();
        $this->getJson('/admin/audit-log', $reviewer)->assertForbidden();
        $this->postJson('/admin/trade-relationships', [], $reviewer)->assertForbidden();
        $this->postJson('/medicines', [], $support)->assertForbidden();
        $this->postJson('/medicines', [], $reviewer)->assertForbidden();
        $this->postJson("/admin/orgs/$customer/status", ['status' => 'verified'], $reviewer)->assertForbidden();

        $url = "/admin/orgs/$pending/status";
        $this->postJson($url, ['status' => 'verified'], $reviewer)->assertOk();
        $this->postJson($url, ['status' => 'verified'], $reviewer)->assertForbidden();
        $this->postJson($url, ['status' => 'suspended', 'reason' => 'Review'], $reviewer)->assertForbidden();
        $this->postJson($url, ['status' => 'suspended', 'reason' => 'Review'], $support)->assertForbidden();
        foreach ([null, '   ', str_repeat('X', 501), ["not a string"]] as $invalid) {
            $this->postJson($url, ['status' => 'suspended', 'reason' => $invalid], $super)->assertUnprocessable();
        }
        $this->assertDatabaseHas('organizations', ['id' => $pending, 'status' => 'verified']);
        $this->assertDatabaseCount('admin_audit_log', 1);

        $this->postJson($url, ['status' => 'suspended', 'reason' => '  Licence review  '], $super)
            ->assertOk()->assertJsonPath('suspension_reason', 'Licence review');
        $this->assertDatabaseHas('organization_suspensions', ['organization_id' => $pending, 'reason' => 'Licence review']);
        $this->getJson('/admin/orgs?status=suspended', $super)->assertOk()->assertJsonPath('0.suspension_reason', 'Licence review');
        $this->assertArrayNotHasKey('suspension_reason', $this->getJson('/me', $member)->assertOk()->json('org'));
        $this->getJson('/admin/audit-log', $super)->assertOk()->assertJsonPath('0.details.reason', 'Licence review');

        $this->postJson($url, ['status' => 'verified'], $reviewer)->assertForbidden();
        $this->postJson($url, ['status' => 'verified'], $super)->assertOk();
        $this->assertDatabaseMissing('organization_suspensions', ['organization_id' => $pending]);
        $this->getJson('/admin/audit-log', $super)->assertOk()->assertJsonPath('1.details.reason', 'Licence review');
    }
}
