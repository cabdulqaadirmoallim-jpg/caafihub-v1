<?php

namespace App\Services;

use App\Support\ApiError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Commission & fee engine. All money in integer cents; percentages in basis points (100 bps = 1%).
 *
 * Commission, per order line: seller rule -> product category rule -> default rule for the channel.
 * Each line's commission is rounded down to the cent. App fee: one fixed amount per order for the buyer's channel,
 * waived for small orders or a first order when those exemptions are on. Fees are locked on the order when it is placed.
 */
final class FeeEngine
{
    public const CHANNELS = ['b2c', 'b2b_pharmacy', 'b2b_clinic', 'b2b_other'];
    public const CATEGORIES = ['prescription', 'otc'];
    public const MAX_BPS = 5000;          // 50%: guards against typing 50 for 5%
    public const MAX_APP_FEE_CENTS = 1000;

    /** Master switch: fees apply only after an explicit Super Admin activation (newest fee_activation row). */
    public static function active(): bool
    {
        return (bool) (DB::table('fee_activation')->orderByDesc('id')->value('active') ?? false);
    }

    /** Who is buying decides the channel: customers (B2C), pharmacies, clinics, other businesses. */
    public static function channel(object $buyer): string
    {
        if ($buyer->org_type === 'customer') {
            return 'b2c';
        }
        if ($buyer->org_type === 'retailer') {
            return ($buyer->business_kind ?? null) === 'clinic' ? 'b2b_clinic' : 'b2b_pharmacy';
        }
        return 'b2b_other';
    }

    public static function feeChannel(string $channel): string
    {
        return $channel === 'b2c' ? 'b2c' : 'b2b';
    }

    /** amount × bps / 10 000, rounded down, without overflowing */
    public static function bpsOf(int $amount, int $bps): int
    {
        return intdiv($amount, 10000) * $bps + intdiv(($amount % 10000) * $bps, 10000);
    }

    /** The rule rows in effect at $at (newest version per key). */
    public static function commissionRules(?Carbon $at = null): array
    {
        return DB::select(
            'SELECT DISTINCT ON (scope, channel, category, seller_org_id) * FROM commission_rules WHERE effective_from <= ? '
            . 'ORDER BY scope, channel, category, seller_org_id, effective_from DESC, id DESC',
            [($at ?? now())->utc()]
        );
    }

    public static function platformRule(string $feeChannel, ?Carbon $at = null): ?object
    {
        return DB::table('platform_fee_rules')->where('channel', $feeChannel)->where('effective_from', '<=', ($at ?? now())->utc())
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /**
     * @param array<int, array{listing_id:int, amount:int, rx:bool}> $lines goods per listing (qty × unit price)
     * @return array breakdown, ready for lock()
     */
    public static function compute(object $buyer, int $sellerId, array $lines, ?bool $active = null): array
    {
        $active ??= self::active();
        $currency = config('caafihub.currency');
        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new ApiError('Fee policy is not configured', 503);
        }
        $channel = self::channel($buyer);
        $default = null;
        $category = [];
        $seller = null;
        foreach (self::commissionRules() as $r) {
            if ($r->scope === 'default' && $r->channel === $channel) {
                $default = $r;
            } elseif ($r->scope === 'category' && $r->channel === $channel && $r->bps !== null) {
                $category[$r->category] = $r;
            } elseif ($r->scope === 'seller' && (int) $r->seller_org_id === $sellerId && $r->bps !== null) {
                $seller = $r;
            }
        }
        if ($default === null && $active) {
            throw new ApiError('Fee policy is not configured', 503);
        }

        $out = [];
        $subtotal = 0;
        $commission = 0;
        foreach ($lines as $l) {
            $subtotal += (int) $l['amount'];
            if (!$active) { // fees switched off: nothing is charged
                $out[] = ['listing_id' => (int) $l['listing_id'], 'amount_cents' => (int) $l['amount'], 'bps' => 0,
                    'commission_cents' => 0, 'source' => 'inactive', 'rule_id' => null];
                continue;
            }
            $rule = $seller ?? ($category[$l['rx'] ? 'prescription' : 'otc'] ?? $default);
            $bps = (int) $rule->bps;
            $fee = self::bpsOf((int) $l['amount'], $bps);
            $commission += $fee;
            $out[] = ['listing_id' => (int) $l['listing_id'], 'amount_cents' => (int) $l['amount'], 'bps' => $bps,
                'commission_cents' => $fee, 'source' => $rule->scope, 'rule_id' => (int) $rule->id];
        }

        $pf = $active ? self::platformRule(self::feeChannel($channel)) : null;
        $appFee = ($pf && $pf->enabled) ? (int) $pf->fixed_cents : 0;
        $exempt = null;
        if ($appFee > 0 && $pf->small_order_below_cents !== null && $subtotal < (int) $pf->small_order_below_cents) {
            $appFee = 0;
            $exempt = 'small_order';
        } elseif ($appFee > 0 && $pf->first_order_free
            && !DB::table('orders')->where('buyer_org_id', $buyer->id)->where('status', '<>', 'cancelled')->exists()) {
            $appFee = 0;
            $exempt = 'first_order';
        }

        return [
            'channel' => $channel, 'currency' => $currency,
            'subtotal_cents' => $subtotal, 'commission_cents' => $commission, 'app_fee_cents' => $appFee,
            'delivery_fee_cents' => 0, 'buyer_total_cents' => $subtotal + $appFee,
            'seller_payout_cents' => $subtotal - $commission, 'app_fee_exemption' => $exempt,
            'platform_fee_rule_id' => $pf ? (int) $pf->id : null, 'lines' => $out, 'fees_active' => $active,
        ];
    }

    /** Fee locking: stored once, when the order is placed; never recalculated. */
    public static function lock(int $oid, array $b): void
    {
        DB::table('order_fee_breakdowns')->insert([
            'order_id' => $oid, 'channel' => $b['channel'], 'currency' => $b['currency'],
            'subtotal_cents' => $b['subtotal_cents'], 'commission_cents' => $b['commission_cents'],
            'app_fee_cents' => $b['app_fee_cents'], 'delivery_fee_cents' => $b['delivery_fee_cents'],
            'buyer_total_cents' => $b['buyer_total_cents'], 'seller_payout_cents' => $b['seller_payout_cents'],
            'app_fee_exemption' => $b['app_fee_exemption'], 'platform_fee_rule_id' => $b['platform_fee_rule_id'],
            'lines' => json_encode($b['lines']),
        ]);
    }

    /**
     * The locked fees of an order. Orders placed before the fee engine had no fees: commission and app fee 0.
     */
    public static function forOrder(object $order): array
    {
        $f = DB::table('order_fee_breakdowns')->where('order_id', $order->id)->first();
        if (!$f) {
            $t = (int) $order->total_cents;
            return ['channel' => null, 'currency' => config('caafihub.currency'), 'subtotal_cents' => $t, 'commission_cents' => 0,
                'app_fee_cents' => 0, 'delivery_fee_cents' => 0, 'buyer_total_cents' => $t, 'seller_payout_cents' => $t,
                'app_fee_exemption' => null, 'locked' => false];
        }
        return ['channel' => $f->channel, 'currency' => $f->currency, 'subtotal_cents' => (int) $f->subtotal_cents,
            'commission_cents' => (int) $f->commission_cents, 'app_fee_cents' => (int) $f->app_fee_cents,
            'delivery_fee_cents' => (int) $f->delivery_fee_cents, 'buyer_total_cents' => (int) $f->buyer_total_cents,
            'seller_payout_cents' => (int) $f->seller_payout_cents, 'app_fee_exemption' => $f->app_fee_exemption, 'locked' => true];
    }

    /** What each party may see: the buyer never sees the seller's commission or payout. */
    public static function forRole(array $fees, ?string $role): array
    {
        if ($role === 'buyer') {
            unset($fees['commission_cents'], $fees['seller_payout_cents']);
        }
        return $fees;
    }
}
