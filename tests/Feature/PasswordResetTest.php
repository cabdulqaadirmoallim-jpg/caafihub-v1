<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** "Forgot password": reset email through Supabase, then a new password set with the link's recovery session. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-1';
    private const NEW_PW = 'new-horse-battery-2';

    private function register(string $email): void
    {
        $this->postJson('/auth/register', [
            'org_type' => 'customer', 'org_name' => "Org $email", 'name' => 'Owner', 'email' => $email, 'password' => self::PW,
        ])->assertStatus(201);
    }

    private function login(string $email, string $pw): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/auth/login', ['email' => $email, 'password' => $pw]);
    }

    public function test_forgot_sends_the_reset_email_and_answers_the_same_for_unknown_emails(): void
    {
        config(['caafihub.reset_url' => 'https://app.test/reset-password']);
        $this->register('a@x.so');

        $known = $this->postJson('/auth/forgot', ['email' => ' A@x.so '])->assertStatus(202)->json();
        $unknown = $this->postJson('/auth/forgot', ['email' => 'nobody@x.so'])->assertStatus(202)->json();
        $this->assertSame($known, $unknown);
        $this->assertSame([
            ['email' => 'a@x.so', 'redirect_to' => 'https://app.test/reset-password'],
            ['email' => 'nobody@x.so', 'redirect_to' => 'https://app.test/reset-password'],
        ], $this->supabase->recoveries);

        foreach (['', 'not-an-email', ['a@x.so']] as $bad) {
            $this->postJson('/auth/forgot', ['email' => $bad])->assertStatus(400)->assertJsonPath('error', 'enter a valid email');
        }
    }

    public function test_reset_sets_the_new_password_and_signs_out_every_session(): void
    {
        $this->register('b@x.so');
        $old = $this->login('b@x.so', self::PW)->assertStatus(200)->json();
        $this->postJson('/auth/forgot', ['email' => 'b@x.so'])->assertStatus(202);
        $link = $this->supabase->recoveryLinks['b@x.so'];

        $this->postJson('/auth/reset', ['access_token' => $link, 'password' => self::NEW_PW])
            ->assertStatus(200)->assertJsonPath('ok', true);
        $this->assertContains('POST /logout?scope=global', $this->supabase->calls);

        $this->login('b@x.so', self::PW)->assertStatus(401);
        $this->login('b@x.so', self::NEW_PW)->assertStatus(200);
        $this->postJson('/auth/refresh', ['refresh_token' => $old['refresh_token']])->assertStatus(401);
    }

    public function test_reset_refuses_tokens_that_are_not_from_a_reset_link(): void
    {
        $this->register('c@x.so');
        $uid = $this->supabase->idFor('c@x.so');
        $signIn = $this->login('c@x.so', self::PW)->json('token'); // ordinary sign-in session (amr: password)
        $expired = $this->supabase->token($uid, ['amr' => [['method' => 'recovery', 'timestamp' => time()]], 'exp' => time() - 10]);
        $noAmr = $this->supabase->token($uid);

        foreach ([$signIn, $expired, $noAmr, 'garbage', '', ['x']] as $token) {
            $this->postJson('/auth/reset', ['access_token' => $token, 'password' => self::NEW_PW])
                ->assertStatus(400)->assertJsonPath('error', 'reset link is invalid or has expired');
        }
        $this->assertNotContains('PUT /user', $this->supabase->calls);
        $this->login('c@x.so', self::PW)->assertStatus(200);
    }

    public function test_reset_refuses_a_recovery_session_of_an_account_not_linked_to_caafihub(): void
    {
        $this->supabase->users['11111111-2222-4333-8444-555555555555'] = ['email' => 'orphan@x.so', 'password' => self::PW];
        $this->postJson('/auth/forgot', ['email' => 'orphan@x.so'])->assertStatus(202);
        $this->postJson('/auth/reset', ['access_token' => $this->supabase->recoveryLinks['orphan@x.so'], 'password' => self::NEW_PW])
            ->assertStatus(400)->assertJsonPath('error', 'reset link is invalid or has expired');
    }

    public function test_reset_checks_the_new_password(): void
    {
        $this->register('d@x.so');
        $this->postJson('/auth/forgot', ['email' => 'd@x.so']);
        $link = $this->supabase->recoveryLinks['d@x.so'];

        $this->postJson('/auth/reset', ['access_token' => $link, 'password' => 'short'])
            ->assertStatus(400)->assertJsonPath('error', 'password must be at least 8 characters');
        $this->postJson('/auth/reset', ['access_token' => $link, 'password' => self::PW])
            ->assertStatus(400)->assertJsonPath('error', 'new password must be different from the old one');
        $this->login('d@x.so', self::PW)->assertStatus(200);
    }

    public function test_old_accounts_get_no_supabase_account_from_a_reset_request(): void
    {
        // An account from before Supabase keeps working with its old password; a reset request must not change it.
        $org = DB::table('organizations')->insertGetId(['name' => 'Old', 'org_type' => 'customer', 'status' => 'verified']);
        DB::table('users')->insert([
            'org_id' => $org, 'name' => 'Old', 'email' => 'old@x.so', 'role' => 'owner', 'password_hash' => Hash::make(self::PW),
        ]);
        $this->postJson('/auth/forgot', ['email' => 'old@x.so'])->assertStatus(202);
        $this->assertNull(DB::table('users')->where('email', 'old@x.so')->value('supabase_uid'));
        $this->assertNull($this->supabase->idFor('old@x.so'));
        $this->login('old@x.so', self::PW)->assertStatus(200);
    }

    public function test_outages_and_refused_emails(): void
    {
        $this->register('e@x.so');
        // the email sender refusing (rate limit, unauthorised address) is logged; the user still gets the neutral answer
        $this->supabase->mailRefused = true;
        $this->postJson('/auth/forgot', ['email' => 'e@x.so'])->assertStatus(202);
        $this->supabase->mailRefused = false;

        $this->supabase->down = true;
        $this->postJson('/auth/forgot', ['email' => 'e@x.so'])->assertStatus(503);
    }

    public function test_reset_emails_per_address_are_limited(): void
    {
        config(['caafihub.rate_limits.forgot_per_email_per_hour' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/auth/forgot', ['email' => 'f@x.so'])->assertStatus(202);
        }
        $this->postJson('/auth/forgot', ['email' => 'F@x.so'])->assertStatus(429);
        $this->postJson('/auth/forgot', ['email' => 'g@x.so'])->assertStatus(202);
        $this->assertCount(4, $this->supabase->recoveries);
    }

    public function test_pages_are_served(): void
    {
        $this->get('/forgot-password')->assertStatus(200)->assertSee('forgotForm()', false);
        $this->get('/reset-password')->assertStatus(200)->assertSee('resetForm()', false);
        $this->get('/login')->assertStatus(200)->assertSee('href="/forgot-password"', false);
    }
}
