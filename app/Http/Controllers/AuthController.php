<?php

namespace App\Http\Controllers;

use App\Services\Trade;
use App\Support\ApiError;
use App\Support\Input;
use App\Support\LegacyScrypt;
use Firebase\JWT\JWT;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
        try {
            [$oid, $uid] = DB::transaction(function () use ($orgName, $orgType, $status, $licenseNo, $kind, $name, $email, $password) {
                $oid = DB::table('organizations')->insertGetId([
                    'name' => $orgName, 'org_type' => $orgType,
                    'status' => $status, 'license_no' => $licenseNo,
                    'business_kind' => $kind,
                ]);
                $uid = DB::table('users')->insertGetId([
                    'org_id' => $oid, 'name' => $name, 'email' => $email,
                    'password_hash' => Hash::make($password),
                ]);
                return [$oid, $uid];
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('email or license_no already registered', 409);
        }
        return response()->json(['user_id' => $uid, 'org_id' => $oid, 'status' => $status], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $u = DB::selectOne(
            'SELECT * FROM users WHERE email=?',
            [mb_strtolower(Input::strip(Input::str($d, 'email')))]
        );
        $password = Input::str($d, 'password');
        $ok = false;
        if ($u && LegacyScrypt::isLegacy($u->password_hash)) {
            // hash written by the Flask prototype (scrypt): accept once, then upgrade to Laravel's hasher
            $ok = LegacyScrypt::verify($password, $u->password_hash);
            if ($ok) {
                DB::table('users')->where('id', $u->id)->update(['password_hash' => Hash::make($password)]);
            }
        } elseif ($u) {
            $ok = Hash::check($password, $u->password_hash);
        }
        if (!$ok) {
            throw new ApiError('Wrong email or password', 401);
        }
        $token = JWT::encode(
            ['sub' => (string) $u->id, 'exp' => time() + 12 * 3600],
            config('caafihub.secret'),
            'HS256'
        );
        return response()->json(['token' => $token]);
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
        ]);
    }
}
