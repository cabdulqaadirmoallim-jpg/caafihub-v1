<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Trade-map rules (can_trade / can_sell / shelf_cutoff) — data-driven via trade_relationships. */
final class Trade
{
    public const ORG_TYPES = ['customer', 'retailer', 'wholesaler', 'distributor', 'manufacturer'];
    public const PAYMENT_METHODS = ['cod', 'mobile_money', 'credit']; // recorded only, no processing; credit = pay later (Credit)
    public const BUSINESS_KINDS = ['pharmacy', 'clinic'];   // profile label for retailers (UI only)

    public static function policyAllows(string $sellerType, string $buyerType): bool
    {
        return $sellerType !== 'customer' && !in_array($buyerType, ['wholesaler', 'distributor'], true);
    }

    public static function canTrade(string $sellerType, string $buyerType): bool
    {
        if (!self::policyAllows($sellerType, $buyerType)) {
            return false;
        }
        $r = DB::selectOne(
            'SELECT enabled FROM trade_relationships WHERE seller_type=? AND buyer_type=?',
            [$sellerType, $buyerType]
        );
        return $r !== null && (int) $r->enabled === 1;
    }

    public static function canSell(string $orgType): bool
    {
        if ($orgType === 'customer') { return false; }
        return DB::selectOne(
            'SELECT 1 AS ok FROM trade_relationships WHERE seller_type=? AND enabled=1 AND buyer_type NOT IN (\'wholesaler\', \'distributor\')',
            [$orgType]
        ) !== null;
    }

    public static function canBuy(string $orgType): bool
    {
        if (in_array($orgType, ['wholesaler', 'distributor'], true)) { return false; }
        return DB::selectOne(
            'SELECT 1 AS ok FROM trade_relationships WHERE buyer_type=? AND enabled=1 AND seller_type<>\'customer\'',
            [$orgType]
        ) !== null;
    }

    /** Org types that appear in at least one enabled trade relationship. */
    public static function activeTypes(): array
    {
        return array_column(DB::select(
            'SELECT seller_type AS t FROM trade_relationships WHERE enabled=1 '
            . 'UNION SELECT buyer_type FROM trade_relationships WHERE enabled=1'
        ), 't');
    }

    /** Batches closer to expiry than this are not sold (pharma safety). */
    public static function shelfCutoff(): string
    {
        return now()->startOfDay()->addDays((int) config('caafihub.min_shelf_days'))->toDateString();
    }
}
