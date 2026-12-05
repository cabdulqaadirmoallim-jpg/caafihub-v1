<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use App\Support\ApiError;
use App\Support\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manual, externally confirmed platform-custody transfers only.
 * No gateway calls, no assertion that a transfer happened outside this system.
 */
final class FinanceController extends Controller
{
    public function payment(Request $request, string $oid): JsonResponse
    {
        return $this->record($request, (int) $oid, 'payment');
    }

    public function refund(Request $request, string $oid): JsonResponse
    {
        return $this->record($request, (int) $oid, 'refund');
    }

    public function settlement(Request $request, string $oid): JsonResponse
    {
        return $this->record($request, (int) $oid, 'settlement');
    }

    private function record(Request $request, int $oid, string $kind): JsonResponse
    {
        $data = $request->validate([
            'external_reference' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:-]+$/D'],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
        ]);
        $admin = $request->attributes->get('user');
        try {
            $result = DB::transaction(function () use ($oid, $kind, $data, $admin) {
                $order = DB::table('orders')->where('id', $oid)->lockForUpdate()->first();
                if (!$order) {
                    throw new ApiError('order not found', 404);
                }
                $rows = DB::table('financial_entries')->where('order_id', $oid)->get()->keyBy('kind');
                $existing = $rows->get($kind);
                if ($existing) {
                    if ($existing->external_reference === $data['external_reference']
                        && (int) $existing->amount_cents === (int) $data['amount_cents']
                        && $existing->currency === $data['currency']) {
                        return ['entry_id' => $existing->id, 'replayed' => true, 'summary' => self::summary($oid)];
                    }
                    throw new ApiError('Financial operation conflicts with existing records', 409);
                }
                if ($order->status !== 'delivered' || $order->payment_method !== 'mobile_money') {
                    throw new ApiError('Order is not eligible for financial operation', 409);
                }
                $amount = (int) $data['amount_cents'];
                $payment = $rows->get('payment');
                if ($kind === 'payment') {
                    $configured = config('caafihub.finance.commission_bps');
                    $bps = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]);
                    $currency = config('caafihub.currency');
                    if ($configured === null || $configured === '' || $bps === false || !is_string($currency)
                        || !preg_match('/^[A-Z]{3}$/D', $currency)) {
                        throw new ApiError('Financial policy is not configured', 503);
                    }
                    if ($amount !== (int) $order->total_cents || $data['currency'] !== $currency || $order->paid_at !== null) {
                        throw new ApiError('Financial operation conflicts with existing records', 409);
                    }
                } else {
                    if (!$payment || $rows->has('refund') || $rows->has('settlement') || $rows->has('commission')) {
                        throw new ApiError('Financial operation conflicts with existing records', 409);
                    }
                    $bps = (int) $payment->commission_bps;
                    $currency = $payment->currency;
                    $gross = (int) $payment->amount_cents;
                    // Integer arithmetic without overflowing gross * bps.
                    $fee = intdiv($gross, 10000) * $bps + intdiv(($gross % 10000) * $bps, 10000);
                    $expected = $kind === 'refund' ? $gross : $gross - $fee;
                    if ($amount !== $expected || $data['currency'] !== $currency) {
                        throw new ApiError('Financial operation conflicts with existing records', 409);
                    }
                    if ($kind === 'settlement' && $fee > 0) {
                        self::append($oid, (int) $admin->id, 'commission', $fee, $currency, $bps, null);
                    }
                }
                $id = self::append($oid, (int) $admin->id, $kind, $amount, $currency, $bps, $data['external_reference']);
                if ($kind === 'payment') {
                    DB::table('orders')->where('id', $oid)->update(['paid_at' => now()->utc()]);
                }
                AuditLog::record($admin, 'finance.' . $kind, 'order', (string) $oid, ['entry_id' => $id, 'amount_cents' => $amount, 'currency' => $currency]);
                return ['entry_id' => $id, 'replayed' => false, 'summary' => self::summary($oid)];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('Financial operation conflicts with existing records', 409);
        }
        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    private static function append(int $oid, int $actor, string $kind, int $amount, string $currency, int $bps, ?string $reference): int
    {
        [$debit, $credit] = match ($kind) {
            'payment' => ['platform_clearing', 'seller_payable'],
            'commission' => ['seller_payable', 'commission_revenue'],
            default => ['seller_payable', 'platform_clearing'],
        };
        return DB::table('financial_entries')->insertGetId([
            'order_id' => $oid, 'actor_user_id' => $actor, 'kind' => $kind,
            'amount_cents' => $amount, 'currency' => $currency, 'commission_bps' => $bps,
            'external_reference' => $reference, 'debit_account' => $debit, 'credit_account' => $credit,
        ]);
    }

    public function reconciliation(Request $request, string $oid): JsonResponse
    {
        if (!DB::table('orders')->where('id', $oid)->exists()) {
            throw new ApiError('order not found', 404);
        }
        return response()->json(self::summary((int) $oid) + [
            'entries' => DB::table('financial_entries')->where('order_id', $oid)->orderBy('id')->get(),
            'external_reconciliation' => 'not_verified',
        ]);
    }

    public function partySummary(Request $request, string $oid): JsonResponse
    {
        $order = DB::table('orders')->where('id', $oid)->first();
        if (!$order || !OrderService::role($order, $request->attributes->get('org'))) {
            throw new ApiError('order not found', 404);
        }
        return response()->json(self::summary((int) $oid));
    }

    private static function summary(int $oid): array
    {
        $rows = DB::table('financial_entries')->where('order_id', $oid)->get()->keyBy('kind');
        $amount = fn (string $kind) => (int) ($rows->get($kind)->amount_cents ?? 0);
        $paid = $amount('payment');
        $refund = $amount('refund');
        $fee = $amount('commission');
        $settled = $amount('settlement');
        return [
            'order_id' => $oid, 'currency' => $rows->get('payment')->currency ?? null,
            'recorded_payment_cents' => $paid, 'recorded_refund_cents' => $refund,
            'commission_cents' => $fee, 'recorded_settlement_cents' => $settled,
            'seller_payable_cents' => $paid - $refund - $fee - $settled,
            'clearing_balance_cents' => $paid - $refund - $settled,
            'status' => $refund ? 'refunded' : ($settled ? 'settled' : ($paid ? 'recorded' : 'unrecorded')),
            'mode' => 'manual_external_confirmation',
        ];
    }
}
