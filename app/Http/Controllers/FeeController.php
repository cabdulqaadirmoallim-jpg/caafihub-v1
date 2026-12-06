<?php

namespace App\Http\Controllers;

use App\Services\FeeEngine;
use App\Support\ApiError;
use App\Support\AuditLog;
use App\Support\Input;
use App\Services\Trade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Commission & fee management (Super Admin) and the checkout quote.
 * Rules are never edited or deleted once in effect: each change adds a dated version with a reason, recorded in the
 * admin audit log with the old and new values. A change that has not started yet (scheduled) may be cancelled.
 * Fees of orders already placed are locked (order_fee_breakdowns) and never change.
 */
final class FeeController extends Controller
{
    /** Buyer: what this cart will cost (goods, app fee, total). Same engine as placing the order. */
    public function quote(Request $request): JsonResponse
    {
        $buyer = $request->attributes->get('org');
        $items = Input::body($request)['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 100) {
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
        $rows = DB::table('listings as l')->join('medicines as m', 'm.id', '=', 'l.medicine_id')
            ->join('organizations as o', 'o.id', '=', 'l.seller_org_id')
            ->whereIn('l.id', array_keys($want))
            ->select('l.id', 'l.seller_org_id', 'l.unit_price_cents', 'l.active', 'm.requires_prescription', 'o.org_type', 'o.status')->get();
        if ($rows->count() !== count($want)) {
            throw new ApiError('unknown listing', 404);
        }
        if ($rows->pluck('seller_org_id')->unique()->count() !== 1) {
            throw new ApiError('one order can contain items from one seller only');
        }
        $s = $rows->first();
        if ((int) $s->seller_org_id === (int) $buyer->id || $s->status !== 'verified' || !Trade::canTrade($s->org_type, $buyer->org_type)) {
            throw new ApiError('you cannot buy from this seller', 403);
        }
        $lines = $rows->map(fn ($r) => ['listing_id' => (int) $r->id, 'amount' => $want[$r->id] * (int) $r->unit_price_cents,
            'rx' => (bool) $r->requires_prescription])->values()->all();
        $b = FeeEngine::compute($buyer, (int) $s->seller_org_id, $lines);
        return response()->json(FeeEngine::forRole([
            'currency' => $b['currency'], 'subtotal_cents' => $b['subtotal_cents'], 'app_fee_cents' => $b['app_fee_cents'],
            'delivery_fee_cents' => $b['delivery_fee_cents'], 'buyer_total_cents' => $b['buyer_total_cents'],
            'app_fee_exemption' => $b['app_fee_exemption'], 'fees_active' => $b['fees_active'],
        ], 'buyer'))->header('Cache-Control', 'no-store');
    }

    /** Super Admin: rules in effect now, scheduled changes, and recent history. */
    public function index(): JsonResponse
    {
        $now = now();
        $current = FeeEngine::commissionRules($now);
        $sellers = DB::table('organizations')->whereIn('id', array_filter(array_map(fn ($r) => $r->seller_org_id, $current)))->pluck('name', 'id');
        foreach ($current as $r) {
            $r->seller_name = $r->seller_org_id ? ($sellers[$r->seller_org_id] ?? null) : null;
        }
        $fees = [];
        foreach (['b2c', 'b2b'] as $ch) {
            $fees[$ch] = FeeEngine::platformRule($ch, $now);
        }
        $act = DB::table('fee_activation as a')->leftJoin('users as u', 'u.id', '=', 'a.created_by')
            ->orderByDesc('a.id')->select('a.active', 'a.reason', 'a.created_at', 'u.name as by_name')->first();
        return response()->json([
            'activation' => $act ? ['active' => (bool) $act->active, 'reason' => $act->reason, 'since' => $act->created_at, 'by' => $act->by_name] : ['active' => false],
            'commission' => array_values(array_filter($current, fn ($r) => $r->bps !== null)),
            'platform_fees' => $fees,
            'scheduled' => [
                'commission' => DB::table('commission_rules as c')->leftJoin('organizations as o', 'o.id', '=', 'c.seller_org_id')
                    ->where('c.effective_from', '>', $now->utc())->orderBy('c.effective_from')->select('c.*', 'o.name as seller_name')->get(),
                'platform_fees' => DB::table('platform_fee_rules')->where('effective_from', '>', $now->utc())->orderBy('effective_from')->get(),
            ],
            'limits' => ['max_bps' => FeeEngine::MAX_BPS, 'max_app_fee_cents' => FeeEngine::MAX_APP_FEE_CENTS],
        ])->header('Cache-Control', 'no-store');
    }

    /** Super Admin: new commission version (default, category or seller). bps null removes a category/seller rule. */
    public function setCommission(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $scope = $d['scope'] ?? null;
        if (!in_array($scope, ['default', 'category', 'seller'], true)) {
            throw new ApiError('scope must be default, category or seller', 422);
        }
        $channel = null;
        $category = null;
        $seller = null;
        if ($scope !== 'seller') {
            $channel = $d['channel'] ?? null;
            if (!in_array($channel, FeeEngine::CHANNELS, true)) {
                throw new ApiError('channel must be one of b2c, b2b_pharmacy, b2b_clinic, b2b_other', 422);
            }
        }
        if ($scope === 'category') {
            $category = $d['category'] ?? null;
            if (!in_array($category, FeeEngine::CATEGORIES, true)) {
                throw new ApiError('category must be prescription or otc', 422);
            }
        }
        if ($scope === 'seller') {
            $seller = Input::toInt($d['seller_org_id'] ?? null, 'seller_org_id', 1);
            $org = DB::table('organizations')->where('id', $seller)->first();
            if (!$org || !Trade::canSell($org->org_type)) {
                throw new ApiError('seller not found', 404);
            }
        }
        $remove = array_key_exists('bps', $d) && $d['bps'] === null;
        if ($remove && $scope === 'default') {
            throw new ApiError('the default commission cannot be removed; set it to 0 instead', 422);
        }
        $bps = $remove ? null : Input::toInt($d['bps'] ?? null, 'bps', 0);
        if ($bps !== null && $bps > FeeEngine::MAX_BPS) {
            throw new ApiError('bps must be between 0 and 5000', 422); // FeeEngine::MAX_BPS
        }
        $reason = self::reason($d);
        $from = self::effectiveFrom($d);
        $admin = $request->attributes->get('user');

        $id = DB::transaction(function () use ($scope, $channel, $category, $seller, $bps, $reason, $from, $admin) {
            DB::statement('LOCK TABLE commission_rules IN SHARE ROW EXCLUSIVE MODE');
            $old = DB::table('commission_rules')->where('scope', $scope)->where('channel', $channel)->where('category', $category)
                ->where('seller_org_id', $seller)->where('effective_from', '<=', $from->copy()->utc())
                ->orderByDesc('effective_from')->orderByDesc('id')->first();
            if ($bps === null && (!$old || $old->bps === null)) {
                throw new ApiError('there is no such rule to remove', 404);
            }
            $id = DB::table('commission_rules')->insertGetId([
                'scope' => $scope, 'channel' => $channel, 'category' => $category, 'seller_org_id' => $seller, 'bps' => $bps,
                'effective_from' => $from->copy()->utc(), 'created_by' => $admin->id, 'reason' => $reason,
            ]);
            AuditLog::record($admin, 'fees.commission', 'commission_rule', (string) $id, [
                'scope' => $scope, 'channel' => $channel, 'category' => $category, 'seller_org_id' => $seller,
                'old_bps' => $old ? ($old->bps === null ? null : (int) $old->bps) : null, 'new_bps' => $bps,
                'effective_from' => $from->toIso8601String(), 'reason' => $reason,
            ]);
            return $id;
        });
        return response()->json(['id' => $id], 201);
    }

    /** Super Admin: new app fee version for customers (b2c) or businesses (b2b). */
    public function setPlatformFee(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $channel = $d['channel'] ?? null;
        if (!in_array($channel, ['b2c', 'b2b'], true)) {
            throw new ApiError('channel must be b2c or b2b', 422);
        }
        $enabled = Input::truthy($d['enabled'] ?? false);
        $fixed = Input::toInt($d['fixed_cents'] ?? 0, 'fixed_cents', 0);
        if ($fixed > FeeEngine::MAX_APP_FEE_CENTS) {
            throw new ApiError('fixed_cents must be between 0 and 1000', 422); // FeeEngine::MAX_APP_FEE_CENTS
        }
        $below = array_key_exists('small_order_below_cents', $d) && $d['small_order_below_cents'] !== null
            ? Input::toInt($d['small_order_below_cents'], 'small_order_below_cents', 1) : null;
        if ($below !== null && $below > 100000) {
            throw new ApiError('small_order_below_cents must be between 1 and 100000', 422);
        }
        $first = Input::truthy($d['first_order_free'] ?? false);
        $reason = self::reason($d);
        $from = self::effectiveFrom($d);
        $admin = $request->attributes->get('user');

        $id = DB::transaction(function () use ($channel, $enabled, $fixed, $below, $first, $reason, $from, $admin) {
            DB::statement('LOCK TABLE platform_fee_rules IN SHARE ROW EXCLUSIVE MODE');
            $old = FeeEngine::platformRule($channel, $from);
            $id = DB::table('platform_fee_rules')->insertGetId([
                'channel' => $channel, 'enabled' => $enabled, 'fixed_cents' => $fixed, 'small_order_below_cents' => $below,
                'first_order_free' => $first, 'effective_from' => $from->copy()->utc(), 'created_by' => $admin->id, 'reason' => $reason,
            ]);
            $view = fn ($r) => $r ? ['enabled' => (bool) $r->enabled, 'fixed_cents' => (int) $r->fixed_cents,
                'small_order_below_cents' => $r->small_order_below_cents === null ? null : (int) $r->small_order_below_cents,
                'first_order_free' => (bool) $r->first_order_free] : null;
            AuditLog::record($admin, 'fees.app_fee', 'platform_fee_rule', (string) $id, [
                'channel' => $channel, 'old' => $view($old),
                'new' => ['enabled' => $enabled, 'fixed_cents' => $fixed, 'small_order_below_cents' => $below, 'first_order_free' => $first],
                'effective_from' => $from->toIso8601String(), 'reason' => $reason,
            ]);
            return $id;
        });
        return response()->json(['id' => $id], 201);
    }

    /** Super Admin: cancel a change that has not started yet. Rules already in effect can only be replaced. */
    public function cancelScheduled(Request $request, string $kind, string $id): JsonResponse
    {
        $table = ['commission' => 'commission_rules', 'app-fee' => 'platform_fee_rules'][$kind] ?? null;
        if ($table === null) {
            throw new ApiError('not found', 404);
        }
        $admin = $request->attributes->get('user');
        DB::transaction(function () use ($table, $id, $admin, $kind) {
            $row = DB::table($table)->where('id', (int) $id)->lockForUpdate()->first();
            if (!$row) {
                throw new ApiError('not found', 404);
            }
            if (Carbon::parse($row->effective_from)->lte(now())) {
                throw new ApiError('this change is already in effect; add a new change instead', 409);
            }
            if ($table === 'platform_fee_rules' && DB::table('order_fee_breakdowns')->where('platform_fee_rule_id', $row->id)->exists()) {
                throw new ApiError('this change is already in effect; add a new change instead', 409);
            }
            DB::table($table)->where('id', $row->id)->delete();
            AuditLog::record($admin, 'fees.cancel_scheduled', $kind, (string) $row->id, ['cancelled' => (array) $row]);
        });
        return response()->json(['cancelled' => (int) $id]);
    }

    /**
     * Super Admin: switch commission and app fees on or off for new orders. Explicit approval: requires the exact
     * confirmation word and a reason; recorded in the history. Orders already placed keep their locked fees.
     */
    public function setActivation(Request $request): JsonResponse
    {
        $d = Input::body($request);
        if (!array_key_exists('active', $d) || !is_bool($d['active'])) {
            throw new ApiError('active must be true or false', 422);
        }
        $active = $d['active'];
        if ($active && ($d['confirm'] ?? null) !== 'ACTIVATE') {
            throw new ApiError('confirm with the word ACTIVATE to switch fees on', 422);
        }
        $reason = self::reason($d);
        $admin = $request->attributes->get('user');
        DB::transaction(function () use ($active, $reason, $admin) {
            DB::statement('LOCK TABLE fee_activation IN SHARE ROW EXCLUSIVE MODE');
            $was = FeeEngine::active();
            if ($was === $active) {
                throw new ApiError($active ? 'fees are already on' : 'fees are already off', 409);
            }
            $id = DB::table('fee_activation')->insertGetId(['active' => $active, 'reason' => $reason, 'created_by' => $admin->id]);
            AuditLog::record($admin, 'fees.activation', 'fee_activation', (string) $id, ['old' => $was, 'new' => $active, 'reason' => $reason]);
        });
        return response()->json(['active' => $active], 201);
    }

    /** Super Admin: what the live preview shows, worked out by the same engine (nothing is saved). */
    public function preview(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $channel = $d['channel'] ?? null;
        if (!in_array($channel, FeeEngine::CHANNELS, true)) {
            throw new ApiError('channel must be one of b2c, b2b_pharmacy, b2b_clinic, b2b_other', 422);
        }
        $amount = Input::toInt($d['subtotal_cents'] ?? null, 'subtotal_cents', 1);
        if ($amount > 100000000) {
            throw new ApiError('subtotal_cents is too large', 422);
        }
        $seller = isset($d['seller_org_id']) && $d['seller_org_id'] !== null ? Input::toInt($d['seller_org_id'], 'seller_org_id', 1) : 0;
        $buyer = (object) ['id' => 0, 'org_type' => match ($channel) { 'b2c' => 'customer', 'b2b_other' => 'wholesaler', default => 'retailer' },
            'business_kind' => $channel === 'b2b_clinic' ? 'clinic' : 'pharmacy'];
        // shows the configured rates even while fees are switched off (fees_active says whether they apply now)
        $b = FeeEngine::compute($buyer, $seller, [['listing_id' => 0, 'amount' => $amount, 'rx' => Input::truthy($d['prescription'] ?? false)]], true);
        $b['fees_active'] = FeeEngine::active();
        unset($b['lines'][0]['listing_id']);
        $b['revenue_cents'] = $b['commission_cents'] + $b['app_fee_cents'];
        return response()->json($b);
    }

    /**
     * Super Admin: CaafiHub revenue from locked order fees. Earned = delivered orders. Held = mobile-money orders
     * (CaafiHub has the money). To collect = cash-on-delivery and pay-later orders (the seller has the money).
     */
    public function revenue(Request $request): JsonResponse
    {
        $days = Input::toInt($request->query('days', 30), 'days', 1);
        if ($days > 366) {
            throw new ApiError('days must be between 1 and 366', 422);
        }
        $since = now()->subDays($days)->utc();
        $rows = DB::table('orders as o')->join('order_fee_breakdowns as f', 'f.order_id', '=', 'o.id')
            ->where('o.created_at', '>=', $since)->where('o.status', '<>', 'cancelled')
            ->selectRaw("f.channel, o.payment_method, (o.status = 'delivered') AS delivered, COUNT(*) AS orders, "
                . 'SUM(f.subtotal_cents) AS goods, SUM(f.commission_cents) AS commission, SUM(f.app_fee_cents) AS app_fee')
            ->groupBy('f.channel', 'o.payment_method', DB::raw("(o.status = 'delivered')"))->get();
        $tot = ['orders' => 0, 'goods_cents' => 0, 'commission_cents' => 0, 'app_fee_cents' => 0];
        $by = [];
        $earned = ['commission_cents' => 0, 'app_fee_cents' => 0];
        $collect = ['held_cents' => 0, 'to_collect_cents' => 0];
        foreach ($rows as $r) {
            $c = (int) $r->commission;
            $a = (int) $r->app_fee;
            $tot['orders'] += (int) $r->orders;
            $tot['goods_cents'] += (int) $r->goods;
            $tot['commission_cents'] += $c;
            $tot['app_fee_cents'] += $a;
            $by[$r->channel] ??= ['orders' => 0, 'commission_cents' => 0, 'app_fee_cents' => 0];
            $by[$r->channel]['orders'] += (int) $r->orders;
            $by[$r->channel]['commission_cents'] += $c;
            $by[$r->channel]['app_fee_cents'] += $a;
            if ($r->delivered) {
                $earned['commission_cents'] += $c;
                $earned['app_fee_cents'] += $a;
                $collect[$r->payment_method === 'mobile_money' ? 'held_cents' : 'to_collect_cents'] += $c + $a;
            }
        }
        $recorded = DB::table('financial_entries')->whereIn('kind', ['commission', 'app_fee'])->where('created_at', '>=', $since)
            ->selectRaw('kind, SUM(amount_cents) AS s')->groupBy('kind')->pluck('s', 'kind');
        return response()->json([
            'days' => $days, 'currency' => config('caafihub.currency'),
            'totals' => $tot + ['revenue_cents' => $tot['commission_cents'] + $tot['app_fee_cents']],
            'by_channel' => $by, 'earned' => $earned + ['revenue_cents' => $earned['commission_cents'] + $earned['app_fee_cents']],
            'collection' => $collect,
            'ledger_recorded' => ['commission_cents' => (int) ($recorded['commission'] ?? 0), 'app_fee_cents' => (int) ($recorded['app_fee'] ?? 0)],
        ])->header('Cache-Control', 'no-store');
    }

    /** Super Admin: history of fee changes (who, when, old, new, why). */
    public function auditLog(Request $request): JsonResponse
    {
        return response()->json(DB::table('admin_audit_log as a')->leftJoin('users as u', 'u.id', '=', 'a.admin_user_id')
            ->where('a.action', 'like', 'fees.%')->orderByDesc('a.id')->limit(200)
            ->select('a.id', 'a.action', 'a.target_type', 'a.target_id', 'a.details', 'a.created_at', 'u.name as admin_name')->get()
            ->map(function ($r) { $r->details = json_decode($r->details, true); return $r; }))->header('Cache-Control', 'no-store');
    }

    private static function reason(array $d): string
    {
        $raw = $d['reason'] ?? null;
        $r = is_string($raw) ? Input::strip($raw) : '';
        if ($r === '' || mb_strlen($r) > 500 || str_contains($r, "\0")) {
            throw new ApiError('reason must be between 1 and 500 characters', 422);
        }
        return $r;
    }

    /** now, or a future date-time up to a year ahead (a scheduled change) */
    private static function effectiveFrom(array $d): Carbon
    {
        $raw = $d['effective_from'] ?? null;
        if ($raw === null || $raw === '') {
            return now();
        }
        try {
            $at = is_string($raw) ? Carbon::parse($raw) : null;
        } catch (\Throwable) {
            $at = null;
        }
        if (!$at || $at->lt(now()->subMinute()) || $at->gt(now()->addYear())) {
            throw new ApiError('effective_from must be now or a date within the next year', 422);
        }
        return $at->lt(now()) ? now() : $at;
    }
}
