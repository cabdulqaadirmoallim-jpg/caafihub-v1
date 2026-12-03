<?php

namespace App\Services;

use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/** Business credit between one seller and one buyer: limits, what is owed, what is overdue. */
final class Credit
{
    public const MIN_TERMS = 7;
    public const MAX_TERMS = 120;
    public const MAX_LIMIT_CENTS = 100_000_000_00; // 100 million in the currency, a sanity cap

    /** Open = credit, not paid, not cancelled. Overdue = open and past its due date. */
    private const OWED = "COALESCE(SUM(o.total_cents) FILTER (WHERE o.payment_method='credit' AND o.paid_at IS NULL AND o.status<>'cancelled'),0)";
    private const OVERDUE = "COALESCE(SUM(o.total_cents) FILTER (WHERE o.payment_method='credit' AND o.paid_at IS NULL AND o.status<>'cancelled' AND o.due_date < ?),0)";

    /**
     * Called inside OrderService::place's transaction for a credit order: locks the credit line so two
     * orders cannot both use the last of the limit. Returns the due date (Y-m-d).
     */
    public static function reserve(object $buyer, int $sellerId, int $total): string
    {
        if ($buyer->org_type === 'customer') {
            throw new ApiError('only businesses can buy on credit', 403);
        }
        $line = DB::selectOne(
            'SELECT * FROM credit_lines WHERE seller_org_id=? AND buyer_org_id=? AND active=1 FOR UPDATE',
            [$sellerId, $buyer->id]
        );
        if (!$line) {
            throw new ApiError('no credit line with this seller', 403);
        }
        $sums = DB::selectOne(
            'SELECT ' . self::OWED . ' AS owed, ' . self::OVERDUE . ' AS overdue '
            . 'FROM orders o WHERE o.seller_org_id=? AND o.buyer_org_id=?',
            [now()->toDateString(), $sellerId, $buyer->id]
        );
        if ((int) $sums->overdue > 0) {
            throw new ApiError('you have overdue credit with this seller', 409);
        }
        if ((int) $sums->owed + $total > (int) $line->limit_cents) {
            throw new ApiError('credit limit exceeded', 409);
        }
        return now()->startOfDay()->addDays((int) $line->terms_days)->toDateString();
    }

    /** Credit lines this org gives (as seller) and has (as buyer), with owed / overdue / available amounts. */
    public static function summary(object $org): array
    {
        $today = now()->toDateString();
        $q = fn (string $me, string $other) => DB::select(
            "SELECT c.id, c.seller_org_id, c.buyer_org_id, c.limit_cents, c.terms_days, c.active, c.updated_at, "
            . "x.name AS other_name, x.org_type AS other_type, x.city AS other_city, x.district AS other_district, "
            . self::OWED . ' AS owed_cents, ' . self::OVERDUE . ' AS overdue_cents '
            . "FROM credit_lines c JOIN organizations x ON x.id=c.$other "
            . 'LEFT JOIN orders o ON o.seller_org_id=c.seller_org_id AND o.buyer_org_id=c.buyer_org_id '
            . "WHERE c.$me=? GROUP BY c.id, x.id ORDER BY x.name COLLATE \"C\"",
            [$today, $org->id]
        );
        $cast = function (array $rows): array {
            foreach ($rows as $r) {
                $r->owed_cents = (int) $r->owed_cents;
                $r->overdue_cents = (int) $r->overdue_cents;
                $r->available_cents = $r->active ? max(0, (int) $r->limit_cents - $r->owed_cents) : 0;
            }
            return $rows;
        };
        return [
            'given'    => $cast($q('seller_org_id', 'buyer_org_id')),
            'received' => $cast($q('buyer_org_id', 'seller_org_id')),
            // businesses this org has sold to and may offer credit to (no line yet)
            'candidates' => DB::select(
                'SELECT DISTINCT b.id, b.name, b.org_type, b.city, b.district FROM orders o '
                . 'JOIN organizations b ON b.id=o.buyer_org_id '
                . 'JOIN trade_relationships t ON t.seller_type=? AND t.buyer_type=b.org_type AND t.enabled=1 '
                . "WHERE o.seller_org_id=? AND b.org_type<>'customer' AND b.status='verified' "
                . 'AND NOT EXISTS (SELECT 1 FROM credit_lines c WHERE c.seller_org_id=o.seller_org_id AND c.buyer_org_id=b.id) '
                . 'ORDER BY b.name',
                [$org->org_type, $org->id]
            ),
        ];
    }
}
