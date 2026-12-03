<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Port of @auth(admin=, verified=). Usage: auth.jwt  |  auth.jwt:admin  |  auth.jwt:verified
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

        if (config('services.supabase.enabled')) {
            try {
                $identity = app(\App\Services\SupabaseAuth::class)->user(substr($h, 7));
                $id = $identity['id'] ?? null;
                if (!is_string($id) || !\Illuminate\Support\Str::isUuid($id)
                    || ($identity['is_anonymous'] ?? false)) {
                    throw new UnexpectedValueException('bad identity');
                }
            } catch (\Throwable) {
                throw new ApiError('Invalid or expired token', 401);
            }
            $user = DB::table('users')->where('supabase_user_id', $id)->first();
        } else {
            try {
                $claims = JWT::decode(substr($h, 7), new Key(config('caafihub.secret'), 'HS256'));
                $sub = $claims->sub ?? null;
                if (!(is_int($sub) || (is_string($sub) && preg_match('/^\d+$/D', $sub)))) {
                    throw new UnexpectedValueException('bad sub');
                }
                $uid = (int) $sub;
            } catch (\Throwable) {
                throw new ApiError('Invalid or expired token', 401);
            }
            $user = DB::selectOne('SELECT * FROM users WHERE id=?', [$uid]);
        }
        if (!$user) {
            throw new ApiError('Invalid or expired token', 401);
        }
        $org = $user->org_id
            ? DB::selectOne('SELECT * FROM organizations WHERE id=?', [$user->org_id])
            : null;

        $request->attributes->set('user', $user);
        $request->attributes->set('org', $org);

        if (in_array('admin', $flags, true) && $user->role !== 'admin') {
            throw new ApiError('Admin only', 403);
        }
        if (in_array('verified', $flags, true) && ($org === null || $org->status !== 'verified')) {
            throw new ApiError('Organization is not verified yet', 403);
        }

        return $next($request);
    }
}
