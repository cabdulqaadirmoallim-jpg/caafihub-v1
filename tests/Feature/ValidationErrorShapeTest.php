<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Form-validation errors use the same {"error": message} body as every other API error (status 422 kept). */
class ValidationErrorShapeTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_errors_have_the_api_error_shape(): void
    {
        DB::table('users')->insert(['name' => 'Admin', 'email' => 'a@x.so', 'role' => 'admin', 'supabase_uid' => '11111111-2222-4333-8444-555555555555']);
        $this->supabase->users['11111111-2222-4333-8444-555555555555'] = ['email' => 'a@x.so', 'password' => 'x'];
        $token = $this->supabase->token('11111111-2222-4333-8444-555555555555');

        $r = $this->postJson('/admin/finance/orders/1/payment', ['amount_cents' => 'abc'], ['Authorization' => "Bearer $token"]);
        $r->assertStatus(422);
        $this->assertSame(['error'], array_keys($r->json()));
        $this->assertIsString($r->json('error'));
        $this->assertNotSame('', $r->json('error'));
    }

    public function test_me_reports_which_switched_features_are_on(): void
    {
        $org = DB::table('organizations')->insertGetId(['name' => 'C', 'org_type' => 'customer', 'status' => 'verified']);
        DB::table('users')->insert(['org_id' => $org, 'name' => 'C', 'email' => 'c@x.so', 'role' => 'owner', 'supabase_uid' => '22222222-2222-4333-8444-555555555555']);
        $this->supabase->users['22222222-2222-4333-8444-555555555555'] = ['email' => 'c@x.so', 'password' => 'x'];
        $h = ['Authorization' => 'Bearer ' . $this->supabase->token('22222222-2222-4333-8444-555555555555')];
        config(['caafihub.mfa.required' => false, 'caafihub.prescriptions.enabled' => false]);
        $this->getJson('/me', $h)->assertStatus(200)->assertJsonPath('features', ['mfa' => false, 'prescriptions' => false]);
        config(['caafihub.mfa.required' => true, 'caafihub.prescriptions.enabled' => true]);
        $this->getJson('/me', $h)->assertStatus(200)->assertJsonPath('features', ['mfa' => true, 'prescriptions' => true]);
    }
}
