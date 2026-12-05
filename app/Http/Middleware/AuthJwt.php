<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use App\Services\SupabaseAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Port of @auth(admin=, verified=). Accepts Supabase Auth access tokens. Usage: auth.jwt  |  auth.jwt:admin  |  auth.jwt:verified
 * Exposes the caller as $request->attributes 'user' and 'org'.
 */
class AuthJwt
{
    public function handle(Request $request, Closure $next, string ...$flags): Response
    {
        $h = (string) $request->header('Authorization', '');
        if (!str_starts_with($h, 'Bearer ')) {
            throw new ApiError('Login required', 401);
        }

        try {
            $sid = SupabaseAuth::verify(substr($h, 7)); // Supabase access token: signature, exp, iss, aud
        } catch (ApiError $e) {
            throw $e; // Supabase keys unreachable -> 503, not "logged out"
        } catch (\Throwable) {
            throw new ApiError('Invalid or expired token', 401);
        }

        $user = DB::selectOne('SELECT * FROM users WHERE supabase_uid=?', [$sid]);
        if (!$user) {
            throw new ApiError('Invalid or expired token', 401);
        }
        $org = $user->org_id
            ? DB::selectOne('SELECT * FROM organizations WHERE id=?', [$user->org_id])
            : null;

        $request->attributes->set('user', $user);
        $request->attributes->set('org', $org);

        $adminScopes = [
            'admin' => ['admin'],
            'admin-review' => ['admin', 'admin_reviewer'],
            'admin-orders' => ['admin', 'admin_support'],
        ];
        foreach ($flags as $flag) {
            if (isset($adminScopes[$flag]) && ($user->org_id !== null || !in_array($user->role, $adminScopes[$flag], true))) {
                throw new ApiError('Admin only', 403);
            }
        }
        if (in_array('verified', $flags, true) && ($org === null || $org->status !== 'verified')) {
            throw new ApiError('Organization is not verified yet', 403);
        }

        // When enabled, all trading and admin routes require a signed AAL2 session.
        // /me, logout and MFA setup remain reachable at AAL1.
        $protected = in_array('verified', $flags, true) || (bool) array_intersect($flags, array_keys($adminScopes));
        if ($protected && config('caafihub.mfa.required') && SupabaseAuth::assurance(substr($h, 7)) !== 'aal2') {
            throw new ApiError('Second factor verification is required', 403);
        }

        return $next($request);
    }
}
