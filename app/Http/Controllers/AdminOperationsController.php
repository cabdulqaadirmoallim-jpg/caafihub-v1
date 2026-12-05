<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminOperationsController extends Controller
{
    public function orders(Request $request): JsonResponse
    {
        $filters = $request->validate(self::pageRules() + [
            'status' => ['sometimes', 'in:placed,confirmed,shipped,delivered,cancelled'],
            'stuck' => ['sometimes', 'boolean'],
            'buyer_org_id' => ['sometimes', 'integer', 'min:1'],
            'seller_org_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = DB::table('orders as o')
            ->join('organizations as b', 'b.id', '=', 'o.buyer_org_id')
            ->join('organizations as s', 's.id', '=', 'o.seller_org_id')
            ->select('o.id', 'o.status', 'o.created_at', 'o.buyer_org_id', 'o.seller_org_id',
                'b.org_type as buyer_type', 's.org_type as seller_type');
        if ($request->attributes->get('user')->role === 'admin') {
            $query->addSelect('o.total_cents', 'o.payment_method', 'o.due_date', 'o.paid_at', 's.name as seller_name')
                ->selectRaw("CASE WHEN b.org_type <> 'customer' THEN b.name END AS buyer_name");
        }

        // An open order older than 24 hours. This measures age from placement, not time in the current status.
        $stuck = "o.status IN ('placed','confirmed','shipped') AND o.created_at < ?";
        $cutoff = now('UTC')->subHours(24)->toDateTimeString();
        $query->selectRaw("CASE WHEN $stuck THEN 1 ELSE 0 END AS stuck", [$cutoff]);
        if ($request->boolean('stuck')) {
            $query->whereRaw($stuck, [$cutoff]);
        }
        foreach (['status', 'buyer_org_id', 'seller_org_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where("o.$field", $filters[$field]);
            }
        }

        return response()->json($query->orderByDesc('o.id')->simplePaginate($filters['per_page'] ?? 50)->withQueryString());
    }

    public function creditRisk(Request $request): JsonResponse
    {
        $filters = $request->validate(self::pageRules());
        $today = now()->toDateString(); // Same calendar as the credit reservation and seller ledger.
        $exposure = DB::table('orders')
            ->select('seller_org_id', 'buyer_org_id')
            ->selectRaw('SUM(total_cents)::bigint AS owed_cents')
            ->selectRaw('COALESCE(SUM(total_cents) FILTER (WHERE due_date < ?), 0)::bigint AS overdue_cents', [$today])
            ->where('payment_method', 'credit')->whereNull('paid_at')->where('status', '<>', 'cancelled')
            ->groupBy('seller_org_id', 'buyer_org_id');
        $rows = DB::table('credit_lines as c')
            ->joinSub($exposure, 'e', function ($join) {
                $join->on('e.seller_org_id', '=', 'c.seller_org_id')->on('e.buyer_org_id', '=', 'c.buyer_org_id');
            })
            ->join('organizations as b', 'b.id', '=', 'c.buyer_org_id')
            ->join('organizations as s', 's.id', '=', 'c.seller_org_id')
            ->select('c.id', 'c.seller_org_id', 'c.buyer_org_id', 'c.active', 'c.limit_cents',
                'e.owed_cents', 'e.overdue_cents', 'b.name as buyer_name', 's.name as seller_name')
            ->selectRaw('CASE WHEN c.active = 1 THEN GREATEST(c.limit_cents - e.owed_cents, 0) ELSE 0 END AS available_cents')
            ->where(function ($q) {
                $q->where('e.overdue_cents', '>', 0)->orWhereColumn('e.owed_cents', '>=', 'c.limit_cents');
            })
            ->orderByDesc('e.overdue_cents')->orderByDesc('e.owed_cents')->orderBy('c.id')
            ->simplePaginate($filters['per_page'] ?? 50)->withQueryString();

        return response()->json($rows);
    }

    public function expiryRisk(Request $request): JsonResponse
    {
        $filters = $request->validate(self::pageRules() + [
            'days' => ['sometimes', 'integer', 'min:1', 'max:180'],
        ]);
        $today = now()->startOfDay(); // Same inclusive expiry boundary as order allocation.
        $rows = DB::table('batches as b')->join('listings as l', 'l.id', '=', 'b.listing_id')
            ->join('medicines as m', 'm.id', '=', 'l.medicine_id')
            ->join('organizations as s', 's.id', '=', 'l.seller_org_id')
            ->select('b.id', 'b.batch_no', 'b.expiry_date', 'b.qty_on_hand', 'l.seller_org_id',
                'l.active as listing_active', 's.name as seller_name', 'm.name as medicine_name', 'm.strength', 'm.form')
            ->selectRaw("CASE WHEN b.expiry_date < ? THEN 'expired' ELSE 'expiring' END AS risk", [$today->toDateString()])
            ->where('b.qty_on_hand', '>', 0)
            ->where('b.expiry_date', '<=', $today->copy()->addDays((int) ($filters['days'] ?? 30))->toDateString())
            ->orderBy('b.expiry_date')->orderBy('b.id')
            ->simplePaginate($filters['per_page'] ?? 50)->withQueryString();

        return response()->json($rows);
    }

    private static function pageRules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
