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
        $rows = DB::select(
            'SELECT * FROM organizations WHERE status=? ORDER BY id',
            [is_string($status) ? $status : 'pending']
        );
        return response()->json($rows);
    }

    public function setOrgStatus(Request $request, string $oid): JsonResponse
    {
        $st = Input::body($request)['status'] ?? null;
        if (!is_string($st) || !in_array($st, ['verified', 'suspended', 'pending'], true)) {
            throw new ApiError('status must be verified, suspended or pending');
        }
        $admin = $request->attributes->get('user');
        DB::transaction(function () use ($st, $oid, $admin) {
            $before = DB::selectOne('SELECT status FROM organizations WHERE id=? FOR UPDATE', [(int) $oid]);
            if (!$before) {
                throw new ApiError('organization not found', 404);
            }
            DB::update('UPDATE organizations SET status=? WHERE id=?', [$st, (int) $oid]);
            AuditLog::record($admin, 'org.status', 'organization', (string) (int) $oid,
                ['from' => $before->status, 'to' => $st]);
        });
        return response()->json(['id' => (int) $oid, 'status' => $st]);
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
