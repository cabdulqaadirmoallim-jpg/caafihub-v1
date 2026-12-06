<?php

namespace App\Http\Controllers;

use App\Services\SupabaseAuth;
use App\Services\Trade;
use App\Support\ApiError;
use App\Support\Input;
use App\Support\LegacyScrypt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $orgType = $d['org_type'] ?? null;
        $orgName = Input::strip(Input::str($d, 'org_name'));
        $name = Input::strip(Input::str($d, 'name'));
        $email = mb_strtolower(Input::strip(Input::str($d, 'email')));
        $password = Input::str($d, 'password');
        $licenseNo = Input::strip(Input::str($d, 'license_no'));
        $licenseNo = $licenseNo === '' ? null : $licenseNo;
        $city = Input::place($d, 'city');
        $district = Input::place($d, 'district');

        if (!is_string($orgType)
            || !in_array($orgType, Trade::ORG_TYPES, true)
            || !in_array($orgType, Trade::activeTypes(), true)) {
            throw new ApiError('org_type is not available yet');
        }
        if ($orgName === '' || $name === '' || !str_contains($email, '@')) {
            throw new ApiError('org_name, name and a valid email are required');
        }
        if (mb_strlen($password) < 8) {
            throw new ApiError('password must be at least 8 characters');
        }
        if ($orgType !== 'customer' && $licenseNo === null) {
            throw new ApiError('license_no is required for businesses');
        }

        // Profile label only (a clinic is a retailer; trade rules are untouched).
        $kind = null;
        if ($orgType === 'retailer') {
            $kind = $d['business_kind'] ?? null;
            $kind = ($kind === null || $kind === '') ? 'pharmacy' : $kind;
            if (!is_string($kind) || !in_array($kind, Trade::BUSINESS_KINDS, true)) {
                throw new ApiError('business_kind must be pharmacy or clinic');
            }
        }

        $status = $orgType === 'customer' ? 'verified' : 'pending';
        $supabaseUid = null;
        try {
            // Local rows first (unique email/licence checked by the database), then the Supabase account, all in
            // one transaction: if Supabase refuses, nothing is kept locally.
            [$oid, $uid] = DB::transaction(function () use ($orgName, $orgType, $status, $licenseNo, $kind, $city, $district, $name, $email, $password, &$supabaseUid) {
                $oid = DB::table('organizations')->insertGetId([
                    'name' => $orgName, 'org_type' => $orgType,
                    'status' => $status, 'license_no' => $licenseNo,
                    'business_kind' => $kind, 'city' => $city, 'district' => $district,
                ]);
                $uid = DB::table('users')->insertGetId([
                    'org_id' => $oid, 'name' => $name, 'email' => $email,
                    'password_hash' => 'pending-supabase', // replaced below in the same transaction
                ]);
                $supabaseUid = SupabaseAuth::createUser($email, $password);
                if ($supabaseUid === null) { // email already has a Supabase account
                    throw new ApiError('email or license_no already registered', 409);
                }
                DB::table('users')->where('id', $uid)->update(['supabase_uid' => $supabaseUid, 'password_hash' => null]);
                return [$oid, $uid];
            });
        } catch (\Throwable $e) {
            if ($supabaseUid !== null) {
                SupabaseAuth::deleteUser($supabaseUid); // commit failed after Supabase said yes: undo the account
            }
            if ($e instanceof UniqueConstraintViolationException) {
                throw new ApiError('email or license_no already registered', 409);
            }
            throw $e;
        }
        return response()->json(['user_id' => $uid, 'org_id' => $oid, 'status' => $status], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $email = mb_strtolower(Input::strip(Input::str($d, 'email')));
        $password = Input::str($d, 'password');
        if ($email === '' || $password === '') {
            throw new ApiError('Wrong email or password', 401);
        }

        $session = SupabaseAuth::passwordGrant($email, $password);
        if ($session === null) {
            $session = $this->migrateOnLogin($email, $password);
        }
        // Accounts are linked by Supabase user id only, never by email.
        $linked = $session && DB::selectOne('SELECT 1 FROM users WHERE supabase_uid=?', [$session['user_id']]);
        if (!$linked) {
            throw new ApiError('Wrong email or password', 401);
        }
        return response()->json(self::sessionBody($session));
    }

    /**
     * Users created before the move to Supabase still have a local password hash (Laravel bcrypt, or scrypt from
     * the Flask prototype). On their first correct login, create the Supabase account with the same password,
     * link it, and delete the local hash. Returns the new session, or null if the password is wrong.
     */
    private function migrateOnLogin(string $email, string $password): ?array
    {
        $u = DB::selectOne('SELECT * FROM users WHERE email=? AND supabase_uid IS NULL', [$email]);
        if (!$u || $u->password_hash === null) {
            return null;
        }
        $ok = LegacyScrypt::isLegacy($u->password_hash)
            ? LegacyScrypt::verify($password, $u->password_hash)
            : Hash::check($password, $u->password_hash);
        if (!$ok) {
            return null;
        }
        $sid = SupabaseAuth::createUser($email, $password);
        if ($sid === null) {
            // A Supabase account with this email exists but is not linked to this user: needs an admin to look.
            Log::warning('login migration: email already exists in Supabase but is not linked', ['user_id' => $u->id]);
            return null;
        }
        DB::table('users')->where('id', $u->id)->update(['supabase_uid' => $sid, 'password_hash' => null]);
        return SupabaseAuth::passwordGrant($email, $password);
    }

    /** New access token from a refresh token (the browser calls this when the access token has expired). */
    public function refresh(Request $request): JsonResponse
    {
        $token = Input::str(Input::body($request), 'refresh_token');
        $session = $token === '' ? null : SupabaseAuth::refresh($token);
        if (!$session || !DB::selectOne('SELECT 1 FROM users WHERE supabase_uid=?', [$session['user_id']])) {
            throw new ApiError('Invalid or expired token', 401);
        }
        return response()->json(self::sessionBody($session));
    }

    /** Ends this device's session in Supabase (refresh token revoked). */
    public function logout(Request $request): \Illuminate\Http\Response
    {
        SupabaseAuth::logout((string) $request->bearerToken());
        return response()->noContent();
    }

    /**
     * Step 1 of "forgot password": email a reset link. The answer is the same whether or not the email has an
     * account, so this cannot be used to find out who is registered.
     */
    public function forgot(Request $request): JsonResponse
    {
        $email = mb_strtolower(Input::strip(Input::str(Input::body($request), 'email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiError('enter a valid email');
        }
        // Accounts from before the move to Supabase have no Supabase account until their first login, so Supabase
        // sends them nothing; they still log in with their old password. Creating an account for them here would
        // let anyone who knows their email disable that old password.
        SupabaseAuth::recover($email, (string) config('caafihub.reset_url'));
        return response()->json(['ok' => true], 202);
    }

    /**
     * Step 2: the reset page sends the recovery token from the email link and the new password.
     * Afterwards every session of the account is signed out, so the user logs in again with the new password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $token = Input::str($d, 'access_token');
        $password = Input::str($d, 'password');
        if (mb_strlen($password) < 8) {
            throw new ApiError('password must be at least 8 characters');
        }
        try {
            $sid = $token === '' ? null : SupabaseAuth::verifyRecovery($token);
        } catch (ApiError $e) {
            throw $e; // Supabase unreachable (503)
        } catch (\Throwable $e) {
            $sid = null;
        }
        if ($sid === null || !DB::selectOne('SELECT 1 FROM users WHERE supabase_uid=?', [$sid])) {
            throw new ApiError('reset link is invalid or has expired');
        }
        SupabaseAuth::updatePassword($token, $password);
        SupabaseAuth::logout($token, 'global');
        return response()->json(['ok' => true]);
    }

    private static function sessionBody(array $s): array
    {
        return ['token' => $s['access_token'], 'refresh_token' => $s['refresh_token'], 'expires_in' => $s['expires_in']];
    }

    /** Set where the caller's organization is. Both fields required here (2-60 characters each). */
    public function setLocation(Request $request): JsonResponse
    {
        $org = $request->attributes->get('org');
        if ($org === null) {
            throw new ApiError('no organization', 403);
        }
        $d = Input::body($request);
        $city = Input::place($d, 'city');
        $district = Input::place($d, 'district');
        if ($city === null || $district === null) {
            throw new ApiError('city and district must be 2-60 characters');
        }
        DB::table('organizations')->where('id', $org->id)->update(['city' => $city, 'district' => $district]);
        return response()->json(['city' => $city, 'district' => $district]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('user');
        $org = $request->attributes->get('org');
        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role],
            'org'  => $org,
            // read-only hints for the UI, derived from the trade map (the server still enforces everything)
            'capabilities' => [
                'can_sell' => $org ? Trade::canSell($org->org_type) : false,
                'can_buy'  => $org ? Trade::canBuy($org->org_type) : false,
            ],
            // which switched features the screens should offer (the server still enforces each one)
            'features' => [
                'mfa' => (bool) config('caafihub.mfa.required'),
                'prescriptions' => config('caafihub.prescriptions.enabled') === true,
            ],
        ]);
    }
}
