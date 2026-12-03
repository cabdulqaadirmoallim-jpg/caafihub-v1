<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupabaseAuthTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '12345678-1234-4234-8234-123456789abc';
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.supabase.enabled'=>true,'services.supabase.url'=>'https://auth.example.test','services.supabase.publishable_key'=>'test-key']);
        Http::preventStrayRequests();
    }

    private function identity(bool $linked = true, string $role = 'owner', string $status = 'verified'): void
    {
        $org = DB::table('organizations')->insertGetId(['name'=>'Test','org_type'=>'retailer','status'=>$status]);
        DB::table('users')->insert(['org_id'=>$org,'name'=>'Test','email'=>'test@example.test','password_hash'=>Hash::make('test-password'),'role'=>$role,'supabase_user_id'=>$linked ? self::ID : null]);
        Http::fake(['https://auth.example.test/auth/v1/user'=>Http::response(['id'=>self::ID,'email'=>'test@example.test','user_metadata'=>['role'=>'admin']],200)]);
    }

    public function test_valid_linked_token(): void
    {
        $this->identity();
        $this->getJson('/me',['Authorization'=>'Bearer valid'])->assertOk()->assertJsonPath('user.role','owner');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization','Bearer valid'));
    }

    public function test_missing_token(): void
    {
        $this->getJson('/me')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_provider_rejects_expired_token(): void
    {
        Http::fake(['https://auth.example.test/auth/v1/user'=>Http::response(['message'=>'expired'],401)]);
        $this->getJson('/me',['Authorization'=>'Bearer expired'])->assertUnauthorized();
    }

    public function test_unlinked_identity_cannot_claim_matching_email(): void
    {
        $this->identity(false);
        $this->getJson('/me',['Authorization'=>'Bearer valid'])->assertUnauthorized();
        $this->assertDatabaseHas('users',['email'=>'test@example.test','supabase_user_id'=>null]);
    }

    public function test_user_metadata_cannot_grant_admin(): void
    {
        $this->identity();
        $this->getJson('/admin/orgs',['Authorization'=>'Bearer valid'])->assertForbidden();
    }

    public function test_local_admin_role_is_authoritative(): void
    {
        $this->identity(true,'admin');
        $this->getJson('/admin/orgs',['Authorization'=>'Bearer valid'])->assertOk();
    }

    public function test_suspended_business_is_denied(): void
    {
        $this->identity(true,'owner','suspended');
        $this->getJson('/my/inventory',['Authorization'=>'Bearer valid'])->assertForbidden();
    }
}
