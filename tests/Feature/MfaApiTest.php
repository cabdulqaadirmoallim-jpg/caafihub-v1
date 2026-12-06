<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeSupabase;
use Tests\TestCase;

class MfaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mfa_enrollment_challenge_and_signed_aal2_gate_with_mock_provider(): void
    {
        $factor = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $challenge = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $verified = false;
        $enrolled = false;

        // Mock the provider contract, not TOTP cryptography. JWTs still have real test signatures.
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([FakeSupabase::URL . '/*' => function ($r) use ($factor, $challenge, &$verified, &$enrolled) {
            $path = substr(parse_url($r->url(), PHP_URL_PATH), strlen('/auth/v1'));
            if ($path === '/user' && $r->method() === 'GET' || str_starts_with($path, '/factors')) {
                $bearer = substr($r->header('Authorization')[0] ?? '', 7);
                $claims = (array) JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $bearer)[1]));
                if ($path === '/user') {
                    return Http::response(['id' => $claims['sub'], 'factors' => $enrolled ? [
                        ['id' => $factor, 'factor_type' => 'totp', 'friendly_name' => 'Test', 'status' => $verified ? 'verified' : 'unverified'],
                    ] : []]);
                }
                if ($path === '/factors' && $r->method() === 'POST') {
                    $enrolled = true;
                    return Http::response(['id' => $factor, 'totp' => ['secret' => 'TESTONLY', 'uri' => 'otpauth://totp/Test?secret=TESTONLY']]);
                }
                if ($path === "/factors/$factor/challenge") {
                    return Http::response(['id' => $challenge, 'expires_at' => time() + 60]);
                }
                if ($path === "/factors/$factor/verify") {
                    if ($r['code'] !== '123456' || $r['challenge_id'] !== $challenge) {
                        return Http::response(['error_code' => 'mfa_verification_failed'], 400);
                    }
                    $verified = true;
                    return Http::response(['access_token' => $this->supabase->token($claims['sub'], [
                        'aal' => 'aal2', 'session_id' => $claims['session_id'], 'amr' => [['method' => 'totp', 'timestamp' => time()]],
                    ]), 'refresh_token' => 'mock-refresh', 'expires_in' => 3600]);
                }
                if ($path === "/factors/$factor" && $r->method() === 'DELETE') {
                    $enrolled = $verified = false;
                    return Http::response(['id' => $factor]);
                }
                return Http::response([], 404);
            }
            return $this->supabase->handle($r);
        }]);

        DB::table('users')->insert(['name' => 'Admin', 'email' => 'admin-mfa@test.so', 'role' => 'admin',
            'org_id' => null, 'password_hash' => Hash::make('correct-horse-1')]);
        $token = $this->postJson('/auth/login', ['email' => 'admin-mfa@test.so', 'password' => 'correct-horse-1'])
            ->assertStatus(200)->json('token');
        $auth = ['Authorization' => 'Bearer ' . $token];
        config(['caafihub.mfa.required' => false]);
        $this->getJson('/auth/mfa/factors', $auth)->assertStatus(503);
        $this->getJson('/admin/orgs', $auth)->assertStatus(200);
        config(['caafihub.mfa.required' => true]);

        $this->getJson('/admin/orgs', $auth)->assertStatus(403);
        $this->getJson('/me', $auth)->assertStatus(200);
        $this->getJson('/auth/mfa/factors')->assertStatus(401);
        $this->getJson('/auth/mfa/factors', $auth)->assertStatus(200)->assertJsonPath('aal', 'aal1');
        $this->postJson('/auth/mfa/factors', ['friendly_name' => 'Test'], $auth)->assertStatus(200)
            ->assertJsonPath('factor_id', $factor);
        $this->postJson("/auth/mfa/factors/$factor/challenge", [], $auth)->assertStatus(200)->assertJsonPath('challenge_id', $challenge);
        $this->postJson("/auth/mfa/factors/$factor/verify", ['challenge_id' => $challenge, 'code' => '000000'], $auth)->assertStatus(400);
        $this->deleteJson("/auth/mfa/factors/$factor", [], $auth)->assertStatus(403);
        $upgraded = $this->postJson("/auth/mfa/factors/$factor/verify", ['challenge_id' => $challenge, 'code' => '123456'], $auth)
            ->assertStatus(200)->assertJsonPath('aal', 'aal2')->json('token');
        $auth2 = ['Authorization' => 'Bearer ' . $upgraded];
        $this->getJson('/admin/orgs', $auth)->assertStatus(403);
        $this->getJson('/admin/orgs', $auth2)->assertStatus(200);
        $this->postJson('/auth/mfa/factors', ['friendly_name' => 'Test2'], $auth)->assertStatus(403);
        $this->deleteJson("/auth/mfa/factors/$factor", [], $auth2)->assertStatus(200)->assertJsonPath('reauthenticate', true);
    }
}
