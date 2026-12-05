<?php

namespace App\Http\Controllers;

use App\Services\Trade;
use App\Support\ApiError;
use App\Support\AuditLog;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function orgs(Request $request): JsonResponse
    {
        $status = $request->query('status', 'pending');
        $admin = $request->attributes->get('user');
        $query = DB::table('organizations as o')->select('o.*')
            ->where('o.status', is_string($status) ? $status : 'pending')->orderBy('o.id');
        if ($admin->role === 'admin_reviewer') {
            if ($status !== 'pending') {
                throw new ApiError('Reviewers can only review pending businesses', 403);
            }
            $query->where('o.org_type', '<>', 'customer');
        } else {
            $query->leftJoin('organization_suspensions as s', 's.organization_id', '=', 'o.id')
                ->addSelect('s.reason as suspension_reason');
        }
        return response()->json($query->get());
    }

    public function setOrgStatus(Request $request, string $oid): JsonResponse
    {
        $data = Input::body($request);
        $st = $data['status'] ?? null;
        if (!is_string($st) || !in_array($st, ['verified', 'suspended', 'pending'], true)) {
            throw new ApiError('status must be verified, suspended or pending');
        }
        $admin = $request->attributes->get('user');
        if ($admin->role === 'admin_reviewer' && $st !== 'verified') {
            throw new ApiError('Reviewers can only review pending businesses', 403);
        }

        $reason = null;
        if ($st === 'suspended') {
            $raw = $data['reason'] ?? null;
            $reason = is_string($raw) ? Input::strip($raw) : '';
            if ($reason === '' || mb_strlen($reason) > 500 || str_contains($reason, "\0")) {
                throw new ApiError('Suspension reason must be between 1 and 500 characters', 422);
            }
        }

        DB::transaction(function () use ($st, $oid, $admin, $reason) {
            $before = DB::table('organizations')->select('status', 'org_type')->where('id', (int) $oid)
                ->lockForUpdate()->first();
            if (!$before) {
                throw new ApiError('organization not found', 404);
            }
            if ($admin->role === 'admin_reviewer' && ($before->status !== 'pending' || $before->org_type === 'customer')) {
                throw new ApiError('Reviewers can only review pending businesses', 403);
            }
            DB::table('organizations')->where('id', (int) $oid)->update(['status' => $st]);
            $details = ['from' => $before->status, 'to' => $st];
            if ($reason !== null) {
                DB::table('organization_suspensions')->updateOrInsert(['organization_id' => (int) $oid], ['reason' => $reason]);
                $details['reason'] = $reason;
            } else {
                DB::table('organization_suspensions')->where('organization_id', (int) $oid)->delete();
            }
            AuditLog::record($admin, 'org.status', 'organization', (string) (int) $oid, $details);
        });
        $out = ['id' => (int) $oid, 'status' => $st];
        if ($reason !== null) {
            $out['suspension_reason'] = $reason;
        }
        return response()->json($out);
    }

    public function trade(): JsonResponse
    {
        return response()->json(DB::select(
            'SELECT seller_type, buyer_type, enabled FROM trade_relationships ORDER BY seller_type, buyer_type'
        ));
    }

    public function setTrade(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $s = $d['seller_type'] ?? null;
        $b = $d['buyer_type'] ?? null;
        if (!is_string($s) || !is_string($b)
            || !in_array($s, Trade::ORG_TYPES, true) || !in_array($b, Trade::ORG_TYPES, true)) {
            throw new ApiError('unknown org type');
        }
        $en = Input::truthy($d['enabled'] ?? null) ? 1 : 0;
        if ($en && !Trade::policyAllows($s, $b)) {
            throw new ApiError('Trade relationship is not allowed', 403);
        }
        $admin = $request->attributes->get('user');
        DB::transaction(function () use ($s, $b, $en, $admin) {
            $before = DB::selectOne(
                'SELECT enabled FROM trade_relationships WHERE seller_type=? AND buyer_type=? FOR UPDATE', [$s, $b]
            );
            DB::statement(
                'INSERT INTO trade_relationships(seller_type, buyer_type, enabled) VALUES (?,?,?) '
                . 'ON CONFLICT (seller_type, buyer_type) DO UPDATE SET enabled=EXCLUDED.enabled',
                [$s, $b, $en]
            );
            AuditLog::record($admin, 'trade.set', 'trade_relationship', "$s>$b",
                ['from' => $before ? (bool) $before->enabled : null, 'to' => (bool) $en]);
        });
        return response()->json(['seller_type' => $s, 'buyer_type' => $b, 'enabled' => (bool) $en]);
    }

    /** Latest 200 admin actions, newest first. */
    public function auditLog(): JsonResponse
    {
        $rows = DB::select(
            'SELECT a.id, a.action, a.target_type, a.target_id, a.details, a.created_at, '
            . 'u.id AS admin_user_id, u.email AS admin_email '
            . 'FROM admin_audit_log a JOIN users u ON u.id=a.admin_user_id ORDER BY a.id DESC LIMIT 200'
        );
        foreach ($rows as $r) {
            $r->details = json_decode($r->details);
        }
        return response()->json($rows);
    }
}
