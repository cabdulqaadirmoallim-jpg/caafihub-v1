<?php

namespace App\Services;

use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/**
 * Ordering rules, unchanged from the prototype: one seller per order, FEFO allocation,
 * shelf-life cutoff, MOQ, Rx restriction, strict status machine, cancel restocks.
 *
 * Concurrency: SQLite used BEGIN IMMEDIATE (one writer at a time). PostgreSQL has no
 * global write lock, so the same guarantee is obtained with row locks:
 *   - place():  listings rows (and their batches) are locked FOR UPDATE
 *   - change(): the order row is locked FOR UPDATE (no double restock on double cancel)
 * Deadlocks (rare, multi-item orders) are retried by DB::transaction().
 */
final class OrderService
{
    /** "from>to" => who may do it */
    private const TRANSITIONS = [
        'placed>confirmed'    => 'seller',
        'confirmed>shipped'   => 'seller',
        'shipped>delivered'   => 'buyer',
        'placed>cancelled'    => 'either',
        'confirmed>cancelled' => 'either',
    ];

    private const DEADLOCK_RETRIES = 3;

    /** @param array<int,int> $want listing_id => qty */
    /**
     * @param int|null $expectedTotal the total the buyer saw and confirmed (goods + fees). If it differs from what the
     *                                server works out now, nothing is ordered (409): the buyer must see the new total first.
     *                                Required whenever the order carries fees on top of the goods.
     */
    public static function place(object $buyer, array $want, string $pay, string $address, string $phone, ?int $expectedTotal = null): int
    {
        $cutoff = Trade::shelfCutoff();

        return DB::transaction(function () use ($buyer, $want, $pay, $cutoff, $address, $phone, $expectedTotal) {
            $ids = array_keys($want);
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $rows = DB::select(
                'SELECT l.*, m.name AS mname, m.requires_prescription AS rx, '
                . 'o.org_type AS stype, o.status AS sstatus '
                . 'FROM listings l JOIN medicines m ON m.id=l.medicine_id '
                . 'JOIN organizations o ON o.id=l.seller_org_id '
                . "WHERE l.id IN ($marks) ORDER BY l.id FOR UPDATE OF l",
                $ids
            );
            if (count($rows) !== count($want)) {
                throw new ApiError('unknown listing', 404);
            }
            $sellers = array_unique(array_map(fn ($r) => $r->seller_org_id, $rows));
            if (count($sellers) !== 1) {
                throw new ApiError('one order can contain items from one seller only');
            }
            $sellerId = reset($sellers);
            if ($sellerId === $buyer->id) {
                throw new ApiError('you cannot buy from yourself');
            }
            if ($rows[0]->sstatus !== 'verified') {
                throw new ApiError('seller is not verified', 403);
            }
            if (!Trade::canTrade($rows[0]->stype, $buyer->org_type)) {
                throw new ApiError("{$buyer->org_type} accounts cannot buy from {$rows[0]->stype} accounts", 403);
            }

            $lines = [];
            $total = 0;
            $feeLines = [];
            foreach ($rows as $r) {
                $qty = $want[$r->id];
                if (!$r->active) {
                    throw new ApiError("{$r->mname} is not available", 409);
                }
                if ($qty < $r->min_order_qty) {
                    throw new ApiError("{$r->mname}: minimum order is {$r->min_order_qty}", 400);
                }
                if ($buyer->org_type === 'customer' && $r->rx) {
                    throw new ApiError("{$r->mname} requires a prescription; buy it through a pharmacy", 403);
                }
                $need = $qty;
                $batches = DB::select(
                    'SELECT id, qty_on_hand FROM batches '
                    . 'WHERE listing_id=? AND expiry_date>=? AND qty_on_hand>0 '
                    . 'ORDER BY expiry_date, id FOR UPDATE',
                    [$r->id, $cutoff]
                );
                foreach ($batches as $b) { // FEFO: first-expiry-first-out
                    $take = min($need, $b->qty_on_hand);
                    $lines[] = [$r->id, $b->id, $take, $r->unit_price_cents];
                    $total += $take * $r->unit_price_cents;
                    $need -= $take;
                    if ($need === 0) {
                        break;
                    }
                }
                if ($need > 0) {
                    throw new ApiError("{$r->mname}: not enough stock", 409);
                }
                $feeLines[] = ['listing_id' => (int) $r->id, 'amount' => $qty * (int) $r->unit_price_cents, 'rx' => (bool) $r->rx];
            }
            // commission and app fee, worked out now and locked on the order (later rule changes never touch it)
            $fees = FeeEngine::compute($buyer, (int) $sellerId, $feeLines);
            // price lock: never charge a total the buyer has not seen (fees or prices changed after the quote)
            $mustConfirm = $fees['buyer_total_cents'] !== $fees['subtotal_cents'];
            if (($expectedTotal !== null && $expectedTotal !== $fees['buyer_total_cents']) || ($expectedTotal === null && $mustConfirm)) {
                throw new ApiError('The total changed. Check the new total and order again.', 409);
            }

            // pay later: needs an active credit line with room for this total (locked until commit)
            $due = $pay === 'credit' ? Credit::reserve($buyer, (int) $sellerId, $total) : null;

            $oid = DB::table('orders')->insertGetId([
                'buyer_org_id'   => $buyer->id,
                'seller_org_id'  => $sellerId,
                'payment_method' => $pay,
                'due_date'       => $due,
                'total_cents'    => $total,
                'delivery_address' => $address,
                'delivery_phone'   => $phone,
            ]);
            FeeEngine::lock($oid, $fees);
            self::event($oid, 'placed', $buyer->id);
            foreach ($lines as [$lid, $bid, $qty, $price]) {
                DB::table('order_items')->insert([
                    'order_id' => $oid, 'listing_id' => $lid, 'batch_id' => $bid,
                    'qty' => $qty, 'unit_price_cents' => $price,
                ]);
                DB::update('UPDATE batches SET qty_on_hand=qty_on_hand-? WHERE id=?', [$qty, $bid]);
            }
            return $oid;
        }, self::DEADLOCK_RETRIES);
    }

    /** Append one tracking event (status change or driver assignment). Call inside the change's transaction. */
    public static function event(int $oid, string $kind, ?int $actorOrgId, ?string $note = null): void
    {
        DB::table('order_events')->insert(['order_id' => $oid, 'kind' => $kind, 'actor_org_id' => $actorOrgId, 'note' => $note]);
    }

    /** Seller says who is delivering. Allowed until the order is delivered or cancelled. */
    public static function assignDriver(int $oid, object $org, string $name, string $phone): void
    {
        DB::transaction(function () use ($oid, $org, $name, $phone) {
            $o = DB::selectOne('SELECT * FROM orders WHERE id=? FOR UPDATE', [$oid]);
            $role = $o ? self::role($o, $org) : null;
            if ($role === null) {
                throw new ApiError('order not found', 404);
            }
            if ($role !== 'seller') {
                throw new ApiError('only the seller can do this', 403);
            }
            if (in_array($o->status, ['delivered', 'cancelled'], true)) {
                throw new ApiError('this order is closed', 409);
            }
            DB::update('UPDATE orders SET driver_name=?, driver_phone=? WHERE id=?', [$name, $phone, $oid]);
            self::event($oid, 'driver', $org->id, "$name · $phone");
        }, self::DEADLOCK_RETRIES);
    }

    /** party_role(): 'buyer' | 'seller' | null relative to $org. */
    public static function role(object $order, ?object $org): ?string
    {
        if ($org && $order->buyer_org_id === $org->id) {
            return 'buyer';
        }
        if ($org && $order->seller_org_id === $org->id) {
            return 'seller';
        }
        return null;
    }

    public static function changeStatus(int $oid, mixed $new, ?object $org): void
    {
        DB::transaction(function () use ($oid, $new, $org) {
            $o = DB::selectOne('SELECT * FROM orders WHERE id=?', [$oid]);
            $role = $o ? self::role($o, $org) : null;
            if (!$role) {
                throw new ApiError('order not found', 404);
            }
            // buyer/seller never change, so only parties ever take the row lock; re-read status under it
            $status = DB::selectOne('SELECT status FROM orders WHERE id=? FOR UPDATE', [$oid])->status;

            $allowed = is_string($new) ? (self::TRANSITIONS["$status>$new"] ?? null) : null;
            if ($allowed === null) {
                $shown = $new === null ? 'None' : (is_scalar($new) ? (string) $new : 'invalid');
                throw new ApiError("cannot change status from $status to $shown", 409);
            }
            if ($allowed !== 'either' && $allowed !== $role) {
                throw new ApiError("only the $allowed can do this", 403);
            }
            if ($new === 'cancelled' && DB::selectOne('SELECT paid_at FROM orders WHERE id=?', [$oid])->paid_at !== null) {
                throw new ApiError('a paid order cannot be cancelled', 409); // money changed hands: settle outside the app
            }
            DB::update('UPDATE orders SET status=? WHERE id=?', [$new, $oid]);
            self::event($oid, $new, $org->id);
            if ($new === 'cancelled') { // put stock back
                foreach (DB::select('SELECT batch_id, qty FROM order_items WHERE order_id=?', [$oid]) as $i) {
                    DB::update('UPDATE batches SET qty_on_hand=qty_on_hand+? WHERE id=?', [$i->qty, $i->batch_id]);
                }
            }
        }, self::DEADLOCK_RETRIES);
    }

    /** order_dict() */
    /** @param object|null $viewer the organization asking: decides which fee figures it may see */
    public static function toArray(int $oid, ?object $viewer = null): array
    {
        $o = DB::selectOne(
            'SELECT o.*, b.name AS buyer_name, s.name AS seller_name FROM orders o '
            . 'JOIN organizations b ON b.id=o.buyer_org_id '
            . 'JOIN organizations s ON s.id=o.seller_org_id WHERE o.id=?',
            [$oid]
        );
        $items = DB::select(
            'SELECT i.listing_id, m.name, i.qty, i.unit_price_cents, ba.batch_no, ba.expiry_date '
            . 'FROM order_items i JOIN listings l ON l.id=i.listing_id '
            . 'JOIN medicines m ON m.id=l.medicine_id JOIN batches ba ON ba.id=i.batch_id '
            . 'WHERE i.order_id=? ORDER BY i.id',
            [$oid]
        );
        $d = (array) $o;
        $d['items'] = $items;
        $d['events'] = DB::select('SELECT kind, note, created_at FROM order_events WHERE order_id=? ORDER BY id', [$oid]);
        $d['fees'] = FeeEngine::forRole(FeeEngine::forOrder($o), $viewer ? self::role($o, $viewer) : 'buyer');
        return $d;
    }
}
