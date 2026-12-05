<?php

namespace Tests\Support;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use GuzzleHttp\Promise\PromiseInterface;

/**
 * In-memory stand-in for the Supabase Auth REST API (GoTrue), served through Http::fake().
 * Implements only what the app uses: admin create/delete user, password and refresh-token grants, logout, JWKS,
 * password recovery (recover + update user).
 * Access tokens are real ES256 JWTs signed with a test key published on the fake JWKS endpoint.
 */
final class FakeSupabase
{
    public const URL = 'https://supabase.test';
    public const ANON = 'test-anon-key';
    public const SERVICE = 'test-service-role-key';

    /** @var array<string, array{email:string,password:string}> */
    public array $users = [];
    /** @var array<string, string> refresh token => user id */
    public array $refreshTokens = [];
    /** @var list<string> "METHOD path" of every request */
    public array $calls = [];
    public bool $down = false;
    /** true = the email sender refuses to send (like Supabase's default sender for non-team addresses) */
    public bool $mailRefused = false;
    /** @var list<array{email:string,redirect_to:string}> every reset email asked for */
    public array $recoveries = [];
    /** @var array<string, string> email => access token of the recovery session its last reset link opens */
    public array $recoveryLinks = [];
    public string $kid = 'test-kid-1';

    private static ?array $keys = null; // [kid => [privatePem, jwk]]

    public function handle(Request $r): PromiseInterface
    {
        if ($this->down) {
            return Http::response(['message' => 'upstream down'], 503);
        }
        $path = substr(parse_url($r->url(), PHP_URL_PATH), strlen('/auth/v1'));
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
        $this->calls[] = $r->method() . ' ' . $path . (isset($q['grant_type']) ? '?' . $q['grant_type'] : '')
            . (isset($q['scope']) ? '?scope=' . $q['scope'] : '');
        $d = $r->data();
        $apikey = $r->header('apikey')[0] ?? '';
        $bearer = substr($r->header('Authorization')[0] ?? '', 7);

        if ($r->method() === 'GET' && $path === '/.well-known/jwks.json') {
            return Http::response(['keys' => [self::key($this->kid)[1]]]);
        }
        if (str_starts_with($path, '/admin/')) {
            if ($apikey !== self::SERVICE || $bearer !== self::SERVICE) {
                return Http::response(['code' => 401, 'error_code' => 'no_authorization', 'msg' => 'service role required'], 401);
            }
            if ($r->method() === 'POST' && $path === '/admin/users') {
                foreach ($this->users as $u) {
                    if ($u['email'] === $d['email']) {
                        return Http::response(['code' => 422, 'error_code' => 'email_exists', 'msg' => 'A user with this email address has already been registered'], 422);
                    }
                }
                if (mb_strlen((string) $d['password']) < 6) {
                    return Http::response(['code' => 422, 'error_code' => 'weak_password', 'msg' => 'Password should be at least 6 characters.'], 422);
                }
                $id = (string) Str::uuid();
                $this->users[$id] = ['email' => $d['email'], 'password' => $d['password']];
                return Http::response(['id' => $id, 'email' => $d['email'], 'aud' => 'authenticated', 'role' => 'authenticated']);
            }
            if ($r->method() === 'DELETE' && str_starts_with($path, '/admin/users/')) {
                unset($this->users[substr($path, strlen('/admin/users/'))]);
                return Http::response([]);
            }
        }
        if ($apikey !== self::ANON) {
            return Http::response(['message' => 'Invalid API key'], 401);
        }
        if ($r->method() === 'POST' && $path === '/token' && ($q['grant_type'] ?? '') === 'password') {
            foreach ($this->users as $id => $u) {
                if ($u['email'] === ($d['email'] ?? null) && $u['password'] === ($d['password'] ?? null)) {
                    return Http::response($this->session($id));
                }
            }
            return Http::response(['code' => 400, 'error_code' => 'invalid_credentials', 'msg' => 'Invalid login credentials'], 400);
        }
        if ($r->method() === 'POST' && $path === '/token' && ($q['grant_type'] ?? '') === 'refresh_token') {
            $id = $this->refreshTokens[$d['refresh_token'] ?? ''] ?? null;
            if ($id === null || !isset($this->users[$id])) {
                return Http::response(['code' => 400, 'error_code' => 'refresh_token_not_found', 'msg' => 'Invalid Refresh Token'], 400);
            }
            unset($this->refreshTokens[$d['refresh_token']]); // single use, like Supabase's rotation
            return Http::response($this->session($id));
        }
        if ($r->method() === 'POST' && $path === '/recover') {
            if ($this->mailRefused) {
                return Http::response(['code' => 400, 'error_code' => 'email_address_not_authorized', 'msg' => 'Email address not authorized'], 400);
            }
            $email = (string) ($d['email'] ?? '');
            $this->recoveries[] = ['email' => $email, 'redirect_to' => (string) ($q['redirect_to'] ?? '')];
            $id = $this->idFor($email);
            if ($id !== null) { // the link in the email: a session whose sign-in method is "recovery"
                $this->recoveryLinks[$email] = $this->token($id, ['amr' => [['method' => 'recovery', 'timestamp' => time()]]]);
            }
            return Http::response([]); // same answer whether or not the account exists
        }
        if ($r->method() === 'PUT' && $path === '/user') {
            $claims = (array) JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $bearer . '..')[1] ?: 'e30'));
            $id = $claims['sub'] ?? '';
            if (!isset($this->users[$id]) || ($claims['exp'] ?? 0) <= time()) {
                return Http::response(['code' => 403, 'error_code' => 'bad_jwt', 'msg' => 'invalid JWT'], 403);
            }
            $pw = (string) ($d['password'] ?? '');
            if (mb_strlen($pw) < 6) {
                return Http::response(['code' => 422, 'error_code' => 'weak_password', 'msg' => 'Password should be at least 6 characters.'], 422);
            }
            if ($pw === $this->users[$id]['password']) {
                return Http::response(['code' => 422, 'error_code' => 'same_password', 'msg' => 'New password should be different from the old password.'], 422);
            }
            $this->users[$id]['password'] = $pw;
            return Http::response(['id' => $id, 'email' => $this->users[$id]['email']]);
        }
        if ($r->method() === 'POST' && $path === '/logout') {
            $claims = (array) JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $bearer . '..')[1]));
            $this->refreshTokens = array_filter($this->refreshTokens, fn ($uid) => $uid !== ($claims['sub'] ?? null));
            return Http::response(null, 204);
        }
        return Http::response(['msg' => "fake supabase: no route for {$r->method()} $path"], 404);
    }

    /** A signed access token, as Supabase would issue it; $claims override or (with null) remove claims. */
    public function token(string $uid, array $claims = [], ?string $kid = null): string
    {
        $kid ??= $this->kid;
        $payload = array_filter(array_merge([
            'iss' => self::URL . '/auth/v1', 'aud' => 'authenticated', 'sub' => $uid, 'role' => 'authenticated',
            'iat' => time(), 'exp' => time() + 3600, 'session_id' => (string) Str::uuid(),
        ], $claims), fn ($v) => $v !== null);
        return JWT::encode($payload, self::key($kid)[0], 'ES256', $kid);
    }

    public function idFor(string $email): ?string
    {
        foreach ($this->users as $id => $u) {
            if ($u['email'] === $email) {
                return $id;
            }
        }
        return null;
    }

    private function session(string $id): array
    {
        $refresh = Str::random(40);
        $this->refreshTokens[$refresh] = $id;
        return [
            'access_token' => $this->token($id, ['amr' => [['method' => 'password', 'timestamp' => time()]]]), 'token_type' => 'bearer', 'expires_in' => 3600,
            'refresh_token' => $refresh, 'user' => ['id' => $id, 'email' => $this->users[$id]['email']],
        ];
    }

    /** @return array{0:string,1:array} private key PEM and public JWK for $kid (generated once per test run) */
    public static function key(string $kid): array
    {
        if (!isset(self::$keys[$kid])) {
            $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            openssl_pkey_export($k, $pem);
            $ec = openssl_pkey_get_details($k)['ec'];
            $b64 = fn (string $bin) => rtrim(strtr(base64_encode(str_pad($bin, 32, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');
            self::$keys[$kid] = [$pem, [
                'kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256', 'use' => 'sig', 'kid' => $kid,
                'x' => $b64($ec['x']), 'y' => $b64($ec['y']),
            ]];
        }
        return self::$keys[$kid];
    }
}
