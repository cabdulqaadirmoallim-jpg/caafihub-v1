<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Login through Supabase Auth: sign-up, sessions, refresh, logout, migration of old accounts, outages. */
class SupabaseAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';

    private function register(string $email, string $type = 'customer'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/auth/register', [
            'org_type' => $type, 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email,
            'password' => self::PW, 'license_no' => $type === 'customer' ? null : "LIC-$email",
        ]);
    }

    private function login(string $email, string $pw = self::PW): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/auth/login', ['email' => $email, 'password' => $pw]);
    }

    public function test_register_creates_a_linked_supabase_account_and_login_returns_a_session(): void
    {
        $this->register('new@x.so')->assertStatus(201);
        $sid = DB::table('users')->where('email', 'new@x.so')->value('supabase_uid');
        $this->assertSame($sid, $this->supabase->idFor('new@x.so'));

        $s = $this->login(' NEW@x.so ')->assertStatus(200)->assertJsonStructure(['token', 'refresh_token', 'expires_in'])->json();
        $this->assertSame(3600, $s['expires_in']);
        $this->getJson('/me', ['Authorization' => 'Bearer ' . $s['token']])->assertStatus(200)
            ->assertJsonPath('user.email', 'new@x.so');
        $this->login('new@x.so', 'wrong-password-1')->assertStatus(401)->assertJsonPath('error', 'Wrong email or password');
    }

    public function test_refresh_rotates_the_session_and_logout_revokes_it(): void
    {
        $this->register('r@x.so')->assertStatus(201);
        $s1 = $this->login('r@x.so')->json();

        $s2 = $this->postJson('/auth/refresh', ['refresh_token' => $s1['refresh_token']])->assertStatus(200)->json();
        $this->assertNotSame($s1['refresh_token'], $s2['refresh_token']);
        $this->getJson('/me', ['Authorization' => 'Bearer ' . $s2['token']])->assertStatus(200);
        // refresh tokens are single use
        $this->postJson('/auth/refresh', ['refresh_token' => $s1['refresh_token']])->assertStatus(401);
        $this->postJson('/auth/refresh', ['refresh_token' => ''])->assertStatus(401);
        $this->postJson('/auth/refresh', ['refresh_token' => ['x']])->assertStatus(401);

        $this->postJson('/auth/logout', [], ['Authorization' => 'Bearer ' . $s2['token']])->assertStatus(204);
        $this->postJson('/auth/refresh', ['refresh_token' => $s2['refresh_token']])->assertStatus(401);
        $this->postJson('/auth/logout')->assertStatus(401);
    }

    public function test_duplicate_email_in_supabase_only_is_a_conflict_and_leaves_nothing_behind(): void
    {
        $this->supabase->users['11111111-1111-4111-8111-111111111111'] = ['email' => 'taken@x.so', 'password' => 'other-password'];
        $orgs = DB::table('organizations')->count();
        $this->register('taken@x.so', 'retailer')->assertStatus(409)->assertJsonPath('error', 'email or license_no already registered');
        $this->assertSame($orgs, DB::table('organizations')->count());
        $this->assertFalse(DB::table('users')->where('email', 'taken@x.so')->exists());
        // that Supabase account is not linked to anyone, so it cannot log in to CaafiHub
        $this->login('taken@x.so', 'other-password')->assertStatus(401);
    }

    public function test_local_duplicate_does_not_create_a_supabase_account(): void
    {
        $this->register('dup@x.so')->assertStatus(201);
        $before = count($this->supabase->users);
        $this->register('dup@x.so')->assertStatus(409);
        $this->assertCount($before, $this->supabase->users);
    }

    public function test_old_accounts_move_to_supabase_once_on_first_correct_login(): void
    {
        DB::table('users')->insert([
            'org_id' => null, 'name' => 'Old', 'email' => 'old@x.so', 'password_hash' => Hash::make(self::PW), 'role' => 'admin',
        ]);
        $this->login('old@x.so', 'wrong-password-1')->assertStatus(401);
        $this->assertSame([], $this->supabase->users); // wrong password: nothing created

        $this->login('old@x.so')->assertStatus(200);
        $this->login('old@x.so')->assertStatus(200);
        $creates = array_filter($this->supabase->calls, fn ($c) => $c === 'POST /admin/users');
        $this->assertCount(1, $creates);
        $this->assertNull(DB::table('users')->where('email', 'old@x.so')->value('password_hash'));
    }

    public function test_supabase_outage_is_a_503_not_a_wrong_password(): void
    {
        $this->register('o@x.so')->assertStatus(201);
        $token = $this->login('o@x.so')->json('token');
        $this->getJson('/me', ['Authorization' => "Bearer $token"])->assertStatus(200); // JWKS now cached

        $this->supabase->down = true;
        $this->login('o@x.so')->assertStatus(503)->assertExactJson(['error' => 'Login service unavailable. Try again.']);
        $this->register('o2@x.so')->assertStatus(503);
        $this->assertFalse(DB::table('users')->where('email', 'o2@x.so')->exists()); // rolled back
        // already-issued tokens keep working from the cached signing keys
        $this->getJson('/me', ['Authorization' => "Bearer $token"])->assertStatus(200);
    }

    public function test_missing_configuration_is_a_503(): void
    {
        config(['caafihub.supabase.url' => '']);
        $this->login('x@x.so')->assertStatus(503);
    }

    public function test_invalid_access_claims_are_rejected(): void
    {
        $this->register('claims@x.so')->assertStatus(201);
        $sid = $this->supabase->idFor('claims@x.so');
        foreach ([['exp' => null], ['exp' => time() - 120], ['aud' => 'anon'], ['iss' => 'https://invalid.example/auth/v1']] as $claims) {
            $token = $this->supabase->token($sid, $claims);
            $this->getJson('/me', ['Authorization' => "Bearer $token"])->assertStatus(401);
        }
        $this->getJson('/me')->assertStatus(401);
        $this->getJson('/admin/orgs', ['Authorization' => 'Bearer ' . $this->supabase->token($sid)])->assertStatus(403);
    }

    public function test_signing_key_rotation_is_picked_up(): void
    {
        $this->register('k@x.so')->assertStatus(201);
        $sid = $this->supabase->idFor('k@x.so');
        $this->getJson('/me', ['Authorization' => 'Bearer ' . $this->supabase->token($sid)])->assertStatus(200);

        $this->supabase->kid = 'test-kid-2'; // Supabase rotates; the cached key set does not have the new kid
        $this->getJson('/me', ['Authorization' => 'Bearer ' . $this->supabase->token($sid)])->assertStatus(200);
        // the retired key is no longer published, so its tokens stop working after the refetch
        $this->getJson('/me', ['Authorization' => 'Bearer ' . $this->supabase->token($sid, [], 'test-kid-1')])->assertStatus(401);
    }
}
