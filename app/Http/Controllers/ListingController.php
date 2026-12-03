<?php

namespace App\Http\Controllers;

use App\Services\Trade;
use App\Support\ApiError;
use App\Support\Input;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ListingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $org = $request->attributes->get('org');
        if (!Trade::canSell($org->org_type)) {
            throw new ApiError("{$org->org_type} accounts cannot sell", 403);
        }
        $d = Input::body($request);
        $mid = Input::toInt($d['medicine_id'] ?? null, 'medicine_id');
        $price = Input::toInt($d['unit_price_cents'] ?? null, 'unit_price_cents', 1);
        $moq = Input::toInt(array_key_exists('min_order_qty', $d) ? $d['min_order_qty'] : 1, 'min_order_qty', 1);
        if (!DB::selectOne('SELECT 1 AS ok FROM medicines WHERE id=?', [$mid])) {
            throw new ApiError('unknown medicine', 404);
        }
        try {
            $lid = DB::transaction(fn () => DB::table('listings')->insertGetId([
                'seller_org_id' => $org->id, 'medicine_id' => $mid,
                'unit_price_cents' => $price, 'min_order_qty' => $moq,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('you already have a listing for this medicine', 409);
        }
        return response()->json(['id' => $lid], 201);
    }

    public function addBatch(Request $request, string $lid): JsonResponse
    {
        $org = $request->attributes->get('org');
        $d = Input::body($request);
        $listing = DB::selectOne('SELECT * FROM listings WHERE id=? AND seller_org_id=?', [(int) $lid, $org->id]);
        if (!$listing) {
            throw new ApiError('listing not found', 404);
        }
        $batchNo = Input::strip(Input::str($d, 'batch_no'));
        $qty = Input::toInt($d['qty'] ?? null, 'qty', 1);
        $raw = Input::str($d, 'expiry_date');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $raw, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new ApiError('expiry_date must be YYYY-MM-DD');
        }
        if ($batchNo === '') {
            throw new ApiError('batch_no required');
        }
        if ($raw <= now()->toDateString()) { // ISO dates compare correctly as strings
            throw new ApiError('batch is already expired');
        }
        try {
            $bid = DB::transaction(fn () => DB::table('batches')->insertGetId([
                'listing_id' => $listing->id, 'batch_no' => $batchNo,
                'expiry_date' => $raw, 'qty_on_hand' => $qty,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('batch_no already exists for this listing', 409);
        }
        return response()->json(['id' => $bid], 201);
    }

    public function inventory(Request $request): JsonResponse
    {
        $org = $request->attributes->get('org');
        $rows = DB::select(
            'SELECT l.id AS listing_id, m.name, m.strength, l.unit_price_cents, l.min_order_qty, '
            . 'b.id AS batch_id, b.batch_no, b.expiry_date, b.qty_on_hand '
            . 'FROM listings l JOIN medicines m ON m.id=l.medicine_id '
            . 'LEFT JOIN batches b ON b.listing_id=l.id '
            . 'WHERE l.seller_org_id=? ORDER BY m.name COLLATE "C", b.expiry_date NULLS FIRST',
            [$org->id]
        );
        return response()->json($rows);
    }

    /** Only shows sellers the caller is allowed to buy from (trade_relationships), and only in-stock listings. */
    public function search(Request $request): JsonResponse
    {
        $org = $request->attributes->get('org');
        $q = Input::likeContains(Input::query($request, 'q'));
        // Out-of-stock listings are filtered BEFORE the limit, so the 200 rows returned are all buyable.
        $rows = DB::select(
            'SELECT * FROM (SELECT l.id, l.unit_price_cents, l.min_order_qty, '
            . 'm.id AS medicine_id, m.name, m.generic_name, m.strength, m.form, m.requires_prescription, '
            . 'o.id AS seller_org_id, o.name AS seller_name, o.org_type AS seller_type, '
            . 'COALESCE((SELECT SUM(b.qty_on_hand) FROM batches b '
            . '          WHERE b.listing_id=l.id AND b.expiry_date>=?),0) AS available '
            . 'FROM listings l '
            . 'JOIN medicines m ON m.id=l.medicine_id '
            . 'JOIN organizations o ON o.id=l.seller_org_id '
            . 'JOIN trade_relationships t ON t.seller_type=o.org_type AND t.buyer_type=? AND t.enabled=1 '
            . "WHERE l.active=1 AND o.status='verified' AND o.id<>? "
            . "AND (m.name ILIKE ? ESCAPE '\\' OR m.generic_name ILIKE ? ESCAPE '\\')) s "
            . 'WHERE s.available > 0 '
            . 'ORDER BY s.name COLLATE "C", s.unit_price_cents LIMIT 200',
            [Trade::shelfCutoff(), $org->org_type, $org->id, $q, $q]
        );
        foreach ($rows as $r) {
            $r->available = (int) $r->available; // SUM() of bigint is numeric -> string in PDO
        }
        return response()->json($rows);
    }
}
