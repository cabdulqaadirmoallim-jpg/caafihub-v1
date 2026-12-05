<?php

namespace App\Services;

use App\Support\ApiError;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Server-side client for Supabase Auth (GoTrue REST API) and verifier for its access tokens.
 * Only this class knows Supabase URLs, keys and error formats.
 */
final class SupabaseAuth
{
    public const UNAVAILABLE = 'Login service unavailable. Try again.';

    /** Create a confirmed account (admin API). Returns the Supabase user id, or null if the email is taken. */
    public static function createUser(string $email, string $password): ?string
    {
        $r = self::send(fn () => self::admin()->post(self::url('/admin/users'), [
            'email' => $email, 'password' => $password, 'email_confirm' => true,
        ]));
        if ($r->successful() && is_string($r->json('id'))) {
            return $r->json('id');
        }
        $code = self::errorCode($r);
        if (in_array($code, ['email_exists', 'user_already_exists'], true)) {
            return null;
        }
        if ($code === 'weak_password') {
            throw new ApiError('password must be at least 8 characters');
        }
        self::fail('createUser', $r);
    }

    /** Remove an account created moments ago when the local insert could not be finished. Best effort. */
    public static function deleteUser(string $uid): void
    {
        try {
            self::admin()->delete(self::url('/admin/users/' . rawurlencode($uid)));
        } catch (\Throwable $e) {
            Log::warning('supabase deleteUser failed', ['uid' => $uid, 'error' => $e->getMessage()]);
        }
    }

    /** Email + password sign-in. Returns the session array, or null for wrong credentials / unconfirmed email. */
    public static function passwordGrant(string $email, string $password): ?array
    {
        $r = self::send(fn () => self::public()->post(self::url('/token?grant_type=password'), [
            'email' => $email, 'password' => $password,
        ]));
        return self::session($r, 'passwordGrant');
    }

    /** Exchange a refresh token for a new session. Returns null when the refresh token is invalid or used. */
    public static function refresh(string $refreshToken): ?array
    {
        $r = self::send(fn () => self::public()->post(self::url('/token?grant_type=refresh_token'), [
            'refresh_token' => $refreshToken,
        ]));
        return self::session($r, 'refresh');
    }

    /**
     * Ask Supabase to email a password-reset link. The link signs the user in through Supabase and lands on
     * $redirectTo with a short-lived recovery session in the URL fragment. Supabase answers the same way whether
     * or not the account exists. Throws only when Supabase is unreachable or failing (5xx).
     */
    public static function recover(string $email, string $redirectTo): void
    {
        $r = self::send(fn () => self::public()->post(self::url('/recover?redirect_to=' . rawurlencode($redirectTo)), [
            'email' => $email,
        ]));
        if ($r->successful()) {
            return;
        }
        if ($r->status() >= 500) {
            self::fail('recover', $r);
        }
        // 4xx: rate limit, or the email sender refused (e.g. the default sender only mails the project team).
        // Logged for the operator; the caller still gives the user the same neutral answer.
        Log::warning('supabase recover refused', ['status' => $r->status(), 'error_code' => self::errorCode($r)]);
    }

    /** Set a new password for the user who owns this (recovery) access token. */
    public static function updatePassword(string $accessToken, string $password): void
    {
        $r = self::send(fn () => self::public()->withToken($accessToken)->put(self::url('/user'), [
            'password' => $password,
        ]));
        if ($r->successful()) {
            return;
        }
        $code = self::errorCode($r);
        if ($code === 'weak_password') {
            throw new ApiError('password must be at least 8 characters');
        }
        if ($code === 'same_password') {
            throw new ApiError('new password must be different from the old one');
        }
        if (in_array($r->status(), [401, 403], true) || in_array($code, ['bad_jwt', 'session_not_found', 'user_not_found'], true)) {
            throw new ApiError('reset link is invalid or has expired');
        }
        self::fail('updatePassword', $r);
    }

    /** Revoke this session's refresh tokens. Best effort: the access token still expires on its own. */
    public static function logout(string $accessToken, string $scope = 'local'): void
    {
        try {
            self::public()->withToken($accessToken)->post(self::url('/logout?scope=' . $scope));
        } catch (\Throwable $e) {
            Log::info('supabase logout failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Verify a Supabase access token (signature via JWKS, exp, issuer, audience) and return its user id (sub).
     * Throws UnexpectedValueException (or a php-jwt exception) when the token is not acceptable.
     */
    public static function verify(string $jwt): string
    {
        return self::claims($jwt)->sub;
    }

    /**
     * Like verify(), but also requires that the session was started from a password-reset (recovery) link,
     * so an ordinary sign-in token cannot be used to change the password without the old one.
     */
    public static function verifyRecovery(string $jwt): string
    {
        $claims = self::claims($jwt);
        foreach (is_array($claims->amr ?? null) ? $claims->amr : [] as $a) {
            // "recovery" per the Supabase JWT claims reference; "otp" covers email links verified as one-time codes.
            if (is_object($a) && in_array($a->method ?? null, ['recovery', 'otp'], true)) {
                return $claims->sub;
            }
        }
        throw new UnexpectedValueException('not a recovery session');
    }

    private static function claims(string $jwt): object
    {
        try {
            $claims = JWT::decode($jwt, self::keys(false));
        } catch (UnexpectedValueException $e) {
            // unknown "kid": Supabase may have rotated its signing key since we cached the key set.
            // Refetch at most once a minute, so tokens with made-up kids cannot hammer Supabase.
            if (!str_contains($e->getMessage(), '"kid"') || !Cache::add('supabase.jwks.refetch', 1, 60)) {
                throw $e;
            }
            $claims = JWT::decode($jwt, self::keys(true));
        }
        if (!isset($claims->exp) || !is_int($claims->exp) || $claims->exp <= time()) {
            throw new UnexpectedValueException('bad exp');
        }
        if (($claims->iss ?? null) !== self::url('')) {
            throw new UnexpectedValueException('bad iss');
        }
        $aud = $claims->aud ?? null;
        if (!($aud === 'authenticated' || (is_array($aud) && in_array('authenticated', $aud, true)))) {
            throw new UnexpectedValueException('bad aud');
        }
        $sub = $claims->sub ?? null;
        if (!is_string($sub) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $sub)) {
            throw new UnexpectedValueException('bad sub');
        }
        return $claims;
    }

    // ---------- internals ----------

    /** @return array<string, \Firebase\JWT\Key> */
    private static function keys(bool $fresh): array
    {
        $cacheKey = 'supabase.jwks:' . sha1(self::url(''));
        if ($fresh) {
            Cache::forget($cacheKey);
        }
        $jwks = Cache::remember($cacheKey, config('caafihub.supabase.jwks_ttl'), function () {
            $r = self::send(fn () => self::public()->get(self::url('/.well-known/jwks.json')));
            if (!$r->successful() || !is_array($r->json('keys')) || $r->json('keys') === []) {
                self::fail('jwks', $r);
            }
            return $r->json();
        });
        return JWK::parseKeySet($jwks);
    }

    private static function session(Response $r, string $what): ?array
    {
        if ($r->successful() && is_string($r->json('access_token')) && is_string($r->json('refresh_token'))) {
            return [
                'access_token'  => $r->json('access_token'),
                'refresh_token' => $r->json('refresh_token'),
                'expires_in'    => (int) $r->json('expires_in', 3600),
                'user_id'       => (string) $r->json('user.id', ''),
            ];
        }
        if ($r->status() >= 400 && $r->status() < 500 && $r->status() !== 429) {
            return null; // invalid_credentials, email_not_confirmed, refresh_token_not_found, ...
        }
        self::fail($what, $r);
    }

    private static function errorCode(Response $r): string
    {
        return (string) ($r->json('error_code') ?? $r->json('error') ?? '');
    }

    private static function public(): PendingRequest
    {
        $key = self::config('anon_key');
        return Http::acceptJson()->asJson()->timeout(config('caafihub.supabase.timeout'))->withHeaders(['apikey' => $key]);
    }

    private static function admin(): PendingRequest
    {
        $key = self::config('service_role_key');
        return Http::acceptJson()->asJson()->timeout(config('caafihub.supabase.timeout'))
            ->withHeaders(['apikey' => $key])->withToken($key);
    }

    private static function url(string $path): string
    {
        return self::config('url') . '/auth/v1' . $path;
    }

    private static function config(string $key): string
    {
        $v = (string) config("caafihub.supabase.$key");
        if ($v === '') {
            Log::error("Supabase is not configured: caafihub.supabase.$key is empty");
            throw new ApiError(self::UNAVAILABLE, 503);
        }
        return $v;
    }

    private static function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException $e) {
            Log::error('supabase unreachable', ['error' => $e->getMessage()]);
            throw new ApiError(self::UNAVAILABLE, 503);
        }
    }

    private static function fail(string $what, Response $r): never
    {
        Log::error("supabase $what failed", ['status' => $r->status(), 'error_code' => self::errorCode($r)]);
        throw new ApiError(self::UNAVAILABLE, 503);
    }
}
