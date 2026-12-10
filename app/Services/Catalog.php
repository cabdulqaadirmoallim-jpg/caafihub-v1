<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Listings a buyer may order right now: active, verified seller, trade allowed, not their own, in stock. */
final class Catalog
{
    /**
     * @param string $where extra SQL condition on l (listings) / m (medicines), e.g. "m.name ILIKE ?"
     * @param array  $params values for the placeholders in $where
     * @return list<object> rows: id, unit_price_cents, min_order_qty, medicine_id, name, generic_name, strength, form,
     *                      requires_prescription, seller_org_id, seller_name, seller_type, seller_city,
     *                      seller_district, available (int)
     */
    public static function buyable(object $buyer, string $where, array $params, int $limit = 200): array
    {
        if (!Trade::canBuy($buyer->org_type)) {
            return [];
        }
        // Out-of-stock listings are filtered BEFORE the limit, so the rows returned are all buyable.
        $rows = DB::select(
            'SELECT * FROM (SELECT l.id, l.unit_price_cents, l.min_order_qty, '
            . 'm.id AS medicine_id, m.name, m.generic_name, m.strength, m.form, m.requires_prescription, '
            . 'o.id AS seller_org_id, o.name AS seller_name, o.org_type AS seller_type, '
            . 'o.city AS seller_city, o.district AS seller_district, '
            . 'COALESCE((SELECT SUM(b.qty_on_hand) FROM batches b '
            . '          WHERE b.listing_id=l.id AND b.expiry_date>=?),0) AS available '
            . 'FROM listings l '
            . 'JOIN medicines m ON m.id=l.medicine_id '
            . 'JOIN organizations o ON o.id=l.seller_org_id '
            . 'JOIN trade_relationships t ON t.seller_type=o.org_type AND t.buyer_type=? AND t.enabled=1 '
            . "WHERE l.active=1 AND o.status='verified' AND o.org_type<>'customer' AND o.id<>? AND ($where)) s "
            . 'WHERE s.available > 0 '
            . 'ORDER BY s.name COLLATE "C", s.unit_price_cents LIMIT ' . max(1, $limit),
            array_merge([Trade::shelfCutoff(), $buyer->org_type, $buyer->id], $params)
        );
        foreach ($rows as $r) {
            $r->available = (int) $r->available; // SUM() of bigint is numeric -> string in PDO
        }
        return $rows;
    }
}
