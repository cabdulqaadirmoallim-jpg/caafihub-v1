<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Server support for the prescription screens: names in the list, and the Super Admin staff list. */
class PrescriptionScreensTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, ?int $org = null): array
    {
        $email = $role . '-' . bin2hex(random_bytes(5)) . '@test.so';
        $id = DB::table('users')->insertGetId(['org_id' => $org, 'name' => "User $role",
            'email' => $email, 'password_hash' => Hash::make('correct-horse-1'), 'role' => $role]);
        $token = $this->postJson('/auth/login', ['email' => $email, 'password' => 'correct-horse-1'])->assertStatus(200)->json('token');
        return [$id, ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']];
    }

    public function test_list_names_the_medicine_and_seller_and_staff_list_is_super_admin_only(): void
    {
        $buyer = DB::table('organizations')->insertGetId(['name' => 'Buyer', 'org_type' => 'customer', 'status' => 'verified']);
        $seller = DB::table('organizations')->insertGetId(['name' => 'Hodan Pharmacy', 'org_type' => 'retailer',
            'business_kind' => 'pharmacy', 'license_no' => 'PH-1', 'status' => 'verified']);
        $wholesaler = DB::table('organizations')->insertGetId(['name' => 'WH', 'org_type' => 'wholesaler', 'license_no' => 'WH-1', 'status' => 'verified']);
        [, $admin] = $this->account('admin');
        [, $reviewer] = $this->account('admin_reviewer');
        [, $support] = $this->account('admin_support');
        [, $customer] = $this->account('owner', $buyer);
        [$pid, $pharmacist] = $this->account('owner', $seller);
        $mid = DB::table('medicines')->insertGetId(['name' => 'Amoxicillin', 'strength' => '500mg', 'requires_prescription' => 1]);
        $lid = DB::table('listings')->insertGetId(['medicine_id' => $mid, 'seller_org_id' => $seller, 'unit_price_cents' => 200]);
        DB::table('batches')->insert(['listing_id' => $lid, 'batch_no' => 'B1', 'expiry_date' => now()->addYear()->toDateString(), 'qty_on_hand' => 10]);

        // staff list works while the feature is off and says so
        config(['caafihub.prescriptions.enabled' => false]);
        $r = $this->getJson("/admin/orgs/$seller/staff", $admin)->assertStatus(200)->json();
        $this->assertFalse($r['enabled']);
        $this->assertTrue($r['eligible']);
        $this->assertSame([[$pid, 'owner', false]], array_map(fn ($s) => [$s['id'], $s['role'], $s['authorized']], $r['staff']));
        $this->assertFalse($this->getJson("/admin/orgs/$wholesaler/staff", $admin)->json('eligible'));
        $this->getJson('/admin/orgs/999999/staff', $admin)->assertStatus(404);
        foreach ([$reviewer, $support, $customer, $pharmacist] as $h) {
            $this->getJson("/admin/orgs/$seller/staff", $h)->assertStatus(403);
        }

        config(['caafihub.prescriptions.enabled' => true]);
        $this->postJson("/admin/pharmacists/$pid/authorize", ['license_reference' => 'PHARM-77', 'valid_until' => now()->addYear()->toDateString()], $admin)->assertStatus(200);
        $this->assertTrue($this->getJson("/admin/orgs/$seller/staff", $admin)->json('staff.0.authorized'));

        $this->post('/prescriptions', ['listing_id' => $lid, 'qty' => 1,
            'document' => UploadedFile::fake()->createWithContent('rx.pdf', "%PDF-1.4\n%%EOF")], $customer)->assertStatus(201);
        foreach ([$customer, $pharmacist] as $h) {
            $row = $this->getJson('/prescriptions', $h)->assertStatus(200)->json('0');
            $this->assertSame(['Amoxicillin', '500mg', 'Hodan Pharmacy', 'pending'], [$row['medicine_name'], $row['strength'], $row['seller_name'], $row['status']]);
            $this->assertArrayNotHasKey('encrypted_document', $row);
        }

        $this->deleteJson("/admin/pharmacists/$pid/authorize", [], $admin)->assertStatus(200);
        $this->assertFalse($this->getJson("/admin/orgs/$seller/staff", $admin)->json('staff.0.authorized'));
    }
}
