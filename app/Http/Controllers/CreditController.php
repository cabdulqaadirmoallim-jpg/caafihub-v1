<?php

namespace App\Http\Controllers;

use App\Services\Credit;
use App\Services\Trade;
use App\Support\ApiError;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Business credit lines ("pay later"): sellers set them, buyers see what they can use. */
class CreditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(Credit::summary($request->attributes->get('org')));
    }

    /** Create or change the credit line this seller gives one buyer business. */
    public function upsert(Request $request): JsonResponse
    {
        $seller = $request->attributes->get('org');
        $d = Input::body($request);
        $buyerId = Input::toInt($d['buyer_org_id'] ?? null, 'buyer_org_id', 1);
        $limit = Input::toInt($d['limit_cents'] ?? null, 'limit_cents', 1);
        if ($limit > Credit::MAX_LIMIT_CENTS) {
            throw new ApiError('limit_cents is too large');
        }
        $terms = Input::toInt($d['terms_days'] ?? null, 'terms_days', 1);
        if ($terms < Credit::MIN_TERMS || $terms > Credit::MAX_TERMS) {
            throw new ApiError('terms_days must be between 7 and 120');
        }
        $active = array_key_exists('active', $d) ? (Input::truthy($d['active']) ? 1 : 0) : 1;

        $buyer = DB::selectOne('SELECT * FROM organizations WHERE id=?', [$buyerId]);
        if (!$buyer || $buyer->id === $seller->id || $buyer->status !== 'verified') {
            throw new ApiError('buyer not found', 404);
        }
        if ($buyer->org_type === 'customer' || !Trade::canTrade($seller->org_type, $buyer->org_type)) {
            throw new ApiError('credit can only be given to businesses you sell to', 403);
        }
        DB::statement(
            'INSERT INTO credit_lines(seller_org_id, buyer_org_id, limit_cents, terms_days, active) VALUES (?,?,?,?,?) '
            . 'ON CONFLICT (seller_org_id, buyer_org_id) DO UPDATE SET limit_cents=EXCLUDED.limit_cents, '
            . "terms_days=EXCLUDED.terms_days, active=EXCLUDED.active, updated_at=(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')",
            [$seller->id, $buyer->id, $limit, $terms, $active]
        );
        return response()->json(['buyer_org_id' => $buyer->id, 'limit_cents' => $limit, 'terms_days' => $terms, 'active' => $active]);
    }
}
