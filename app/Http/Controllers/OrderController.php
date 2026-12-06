<?php

namespace App\Http\Controllers;

use App\Services\Catalog;
use App\Services\OrderService;
use App\Services\Trade;
use App\Support\ApiError;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

class OrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $items = $d['items'] ?? null;
        if (!is_array($items) || $items === []) { // a JSON list; a JSON object decodes to stdClass
            throw new ApiError('items required');
        }
        $want = [];
        foreach ($items as $it) {
            if (!$it instanceof stdClass) {
                throw new ApiError('each item must be an object');
            }
            $it = (array) $it;
            $lid = Input::toInt($it['listing_id'] ?? null, 'listing_id');
            $want[$lid] = ($want[$lid] ?? 0) + Input::toInt($it['qty'] ?? null, 'qty', 1);
        }
        $pay = array_key_exists('payment_method', $d) ? $d['payment_method'] : 'cod';
        if (!is_string($pay) || !in_array($pay, Trade::PAYMENT_METHODS, true)) {
            throw new ApiError("payment_method must be one of ('" . implode("', '", Trade::PAYMENT_METHODS) . "')");
        }

        // Delivery details are required on every order (customer, pharmacy and clinic alike).
        $address = Input::strip(Input::str($d, 'delivery_address'));
        if (mb_strlen($address) < 5 || mb_strlen($address) > 300) {
            throw new ApiError('delivery_address is required (5-300 characters)');
        }
        $phone = Input::strip(Input::str($d, 'delivery_phone'));
        if (!self::phoneOk($phone)) {
            throw new ApiError('delivery_phone must be a valid phone number');
        }

        $expected = array_key_exists('expected_total_cents', $d) && $d['expected_total_cents'] !== null
            ? Input::toInt($d['expected_total_cents'], 'expected_total_cents', 1) : null;
        $oid = OrderService::place($request->attributes->get('org'), $want, $pay, $address, $phone, $expected);
        return response()->json(OrderService::toArray($oid, $request->attributes->get('org')), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $org = $request->attributes->get('org');
        $rows = DB::select(
            "SELECT o.id, o.status, o.total_cents, COALESCE(f.buyer_total_cents, o.total_cents) AS buyer_total_cents, "
            . "o.created_at, o.payment_method, o.due_date, o.paid_at, "
            . "CASE WHEN o.buyer_org_id=? THEN 'buyer' ELSE 'seller' END AS my_role, "
            . 'b.name AS buyer_name, s.name AS seller_name FROM orders o '
            . 'JOIN organizations b ON b.id=o.buyer_org_id '
            . 'JOIN organizations s ON s.id=o.seller_org_id '
            . 'LEFT JOIN order_fee_breakdowns f ON f.order_id=o.id '
            . 'WHERE o.buyer_org_id=? OR o.seller_org_id=? ORDER BY o.id DESC LIMIT 200',
            [$org->id, $org->id, $org->id]
        );
        return response()->json($rows);
    }

    /**
     * "Order again": the buyer's past order turned into cart lines from today's catalog.
     * Returns {items: [listing row + qty], unavailable: [names]}; quantities are capped at today's stock.
     * Prices are today's prices, never the old order's.
     */
    public function reorder(Request $request, string $oid): JsonResponse
    {
        $org = $request->attributes->get('org');
        $o = DB::selectOne('SELECT * FROM orders WHERE id=?', [(int) $oid]);
        if (!$o || OrderService::role($o, $org) !== 'buyer') {
            throw new ApiError('order not found', 404);
        }
        $past = DB::select(
            'SELECT i.listing_id, m.name, SUM(i.qty) AS qty FROM order_items i '
            . 'JOIN listings l ON l.id=i.listing_id JOIN medicines m ON m.id=l.medicine_id '
            . 'WHERE i.order_id=? GROUP BY i.listing_id, m.name ORDER BY m.name COLLATE "C"',
            [(int) $oid]
        );
        $ids = array_map(fn ($p) => (int) $p->listing_id, $past);
        $rows = [];
        if ($ids) {
            foreach (Catalog::buyable($org, 'l.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
                $rows[$r->id] = $r;
            }
        }
        $items = [];
        $unavailable = [];
        foreach ($past as $p) {
            $r = $rows[(int) $p->listing_id] ?? null;
            if ($r === null || $r->min_order_qty > $r->available) {
                $unavailable[] = $p->name;
                continue;
            }
            $r->qty = max($r->min_order_qty, min((int) $p->qty, $r->available));
            $items[] = $r;
        }
        return response()->json(['items' => $items, 'unavailable' => $unavailable]);
    }

    /** digits with optional leading + and single spaces/dashes between digits; 7-15 digits in total */
    private static function phoneOk(string $phone): bool
    {
        $digits = preg_replace('/\D/', '', $phone);
        return preg_match('/^\+?\d+(?:[ -]\d+)*$/D', $phone) === 1 && strlen($digits) >= 7 && strlen($digits) <= 15;
    }

    /** Seller sets who delivers the order (name + phone); the buyer sees it on the order. */
    public function driver(Request $request, string $oid): JsonResponse
    {
        $d = Input::body($request);
        $name = preg_replace('/\s+/u', ' ', Input::strip(Input::str($d, 'driver_name'))) ?? '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw new ApiError('driver_name is required (2-60 characters)');
        }
        $phone = Input::strip(Input::str($d, 'driver_phone'));
        if (!self::phoneOk($phone)) {
            throw new ApiError('driver_phone must be a valid phone number');
        }
        OrderService::assignDriver((int) $oid, $request->attributes->get('org'), $name, $phone);
        return response()->json(OrderService::toArray((int) $oid, $request->attributes->get('org')));
    }

    /** The seller records that a credit (pay later) order has been paid. */
    public function markPaid(Request $request, string $oid): JsonResponse
    {
        $org = $request->attributes->get('org');
        DB::transaction(function () use ($oid, $org) {
            $o = DB::selectOne('SELECT * FROM orders WHERE id=? FOR UPDATE', [(int) $oid]);
            $role = $o ? OrderService::role($o, $org) : null;
            if ($role === null) {
                throw new ApiError('order not found', 404);
            }
            if ($role !== 'seller') {
                throw new ApiError('only the seller can do this', 403);
            }
            if ($o->payment_method !== 'credit') {
                throw new ApiError('only credit orders can be marked paid');
            }
            if ($o->status === 'cancelled') {
                throw new ApiError('a cancelled order cannot be marked paid', 409);
            }
            if ($o->paid_at !== null) {
                throw new ApiError('order is already paid', 409);
            }
            DB::update("UPDATE orders SET paid_at=(CURRENT_TIMESTAMP AT TIME ZONE 'UTC') WHERE id=?", [(int) $oid]);
        });
        return response()->json(OrderService::toArray((int) $oid, $request->attributes->get('org')));
    }

    public function show(Request $request, string $oid): JsonResponse
    {
        $o = DB::selectOne('SELECT * FROM orders WHERE id=?', [(int) $oid]);
        if (!$o || !OrderService::role($o, $request->attributes->get('org'))) {
            throw new ApiError('order not found', 404);
        }
        return response()->json(OrderService::toArray((int) $oid, $request->attributes->get('org')));
    }

    public function status(Request $request, string $oid): JsonResponse
    {
        $new = Input::body($request)['status'] ?? null;
        OrderService::changeStatus((int) $oid, $new, $request->attributes->get('org'));
        return response()->json(OrderService::toArray((int) $oid, $request->attributes->get('org')));
    }
}
