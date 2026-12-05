<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PrescriptionApiTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, ?int $org = null): array
    {
        $email = $role . '-' . bin2hex(random_bytes(5)) . '@test.so';
        $id = DB::table('users')->insertGetId(['org_id' => $org, 'name' => 'Test user',
            'email' => $email, 'password_hash' => Hash::make('correct-horse-1'), 'role' => $role]);
        $token = $this->postJson('/auth/login', ['email' => $email, 'password' => 'correct-horse-1'])
            ->assertStatus(200)->json('token');
        return [$id, ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']];
    }

    public function test_encrypted_submission_requires_authorized_pharmacist_and_does_not_unlock_checkout(): void
    {
        $buyer = DB::table('organizations')->insertGetId(['name' => 'Buyer', 'org_type' => 'customer', 'status' => 'verified']);
        $seller = DB::table('organizations')->insertGetId(['name' => 'Seller', 'org_type' => 'retailer',
            'business_kind' => 'pharmacy', 'license_no' => 'TEST-PHARMACY', 'status' => 'verified']);
        $other = DB::table('organizations')->insertGetId(['name' => 'Other', 'org_type' => 'customer', 'status' => 'verified']);
        [, $admin] = $this->account('admin');
        [, $customer] = $this->account('owner', $buyer);
        [, $unrelated] = $this->account('owner', $other);
        [$pharmacistId, $pharmacist] = $this->account('owner', $seller);
        $mid = DB::table('medicines')->insertGetId(['name' => 'Test Rx', 'requires_prescription' => 1]);
        $lid = DB::table('listings')->insertGetId(['medicine_id' => $mid, 'seller_org_id' => $seller, 'unit_price_cents' => 200]);
        DB::table('batches')->insert(['listing_id' => $lid, 'batch_no' => 'RXTEST', 'expiry_date' => now()->addYear()->toDateString(), 'qty_on_hand' => 10]);

        config(['caafihub.prescriptions.enabled' => false]);
        $this->getJson('/prescriptions', $customer)->assertStatus(503);
        config(['caafihub.prescriptions.enabled' => true]);
        $pdf = "%PDF-1.4\n% synthetic test only\n%%EOF";
        $rid = $this->post('/prescriptions', ['listing_id' => $lid, 'qty' => 1,
            'document' => UploadedFile::fake()->createWithContent('test.pdf', $pdf)], $customer)
            ->assertStatus(201)->json('id');
        $stored = DB::table('prescription_requests')->where('id', $rid)->first();
        $this->assertNotSame(base64_encode($pdf), $stored->encrypted_document);
        $this->assertSame($pdf, base64_decode(Crypt::decryptString($stored->encrypted_document), true));
        $this->getJson("/prescriptions/$rid/document", $unrelated)->assertStatus(404);
        $this->getJson("/prescriptions/$rid/document", $pharmacist)->assertStatus(404);
        $decision = ['decision' => 'approved', 'reason' => 'Synthetic test reviewed'];
        $this->postJson("/prescriptions/$rid/review", $decision, $pharmacist)->assertStatus(403);
        $grant = ['license_reference' => 'TEST-PHARMACIST', 'valid_until' => now()->addYear()->toDateString()];
        $this->postJson("/admin/pharmacists/$pharmacistId/authorize", $grant, $customer)->assertStatus(403);
        $this->postJson("/admin/pharmacists/$pharmacistId/authorize", $grant, $admin)->assertStatus(200);
        $this->get("/prescriptions/$rid/document", $pharmacist)->assertStatus(200)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson("/prescriptions/$rid/review", $decision, $pharmacist)->assertStatus(200)
            ->assertJsonPath('dispensing_enabled', false);
        $this->postJson("/prescriptions/$rid/review", $decision, $pharmacist)->assertStatus(409);
        $this->getJson('/prescriptions', $customer)->assertStatus(200)->assertJsonPath('0.status', 'approved');
        $this->postJson('/orders', self::DELIVERY + ['items' => [['listing_id' => $lid, 'qty' => 1]]], $customer)->assertStatus(403);
        $this->deleteJson("/admin/pharmacists/$pharmacistId/authorize", [], $admin)->assertStatus(200);
        $this->get("/prescriptions/$rid/document", $pharmacist)->assertStatus(404);
    }
}
