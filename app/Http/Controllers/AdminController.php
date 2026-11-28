<?php

namespace App\Http\Controllers;

use App\Services\Trade;
use App\Support\ApiError;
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
        $n = DB::transaction(fn () => DB::update('UPDATE organizations SET status=? WHERE id=?', [$st, (int) $oid]));
        if ($n === 0) {
            throw new ApiError('organization not found', 404);
        }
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
        DB::transaction(fn () => DB::statement(
            'INSERT INTO trade_relationships(seller_type, buyer_type, enabled) VALUES (?,?,?) '
            . 'ON CONFLICT (seller_type, buyer_type) DO UPDATE SET enabled=EXCLUDED.enabled',
            [$s, $b, $en]
        ));
        return response()->json(['seller_type' => $s, 'buyer_type' => $b, 'enabled' => (bool) $en]);
    }
}
