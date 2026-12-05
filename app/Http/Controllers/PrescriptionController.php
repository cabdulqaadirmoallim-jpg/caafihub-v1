<?php

namespace App\Http\Controllers;

use App\Support\ApiError;
use App\Support\AuditLog;
use App\Services\Trade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class PrescriptionController extends Controller
{
    private const FIELDS = ['id', 'buyer_user_id', 'buyer_org_id', 'seller_org_id', 'listing_id',
        'requested_qty', 'status', 'reviewed_by', 'reviewed_at', 'created_at'];

    private function enabled(): void
    {
        if (config('caafihub.prescriptions.enabled') !== true) {
            throw new ApiError('Prescription review is not enabled', 503);
        }
    }

    public function authorizePharmacist(Request $request, string $uid): JsonResponse
    {
        $this->enabled();
        $d = $request->validate(['license_reference' => ['required', 'string', 'max:160'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $admin = $request->attributes->get('user');
        DB::transaction(function () use ($uid, $d, $admin) {
            $u = DB::table('users')->where('id', $uid)->lockForUpdate()->first();
            $org = $u && $u->org_id ? DB::table('organizations')->where('id', $u->org_id)->first() : null;
            if (!$org || $org->org_type !== 'retailer' || $org->status !== 'verified'
                || !in_array($org->business_kind, ['pharmacy', 'clinic'], true)
                || !in_array($u->role, ['owner', 'staff'], true)) {
                throw new ApiError('Pharmacist is not authorized', 403);
            }
            DB::table('pharmacist_authorizations')->updateOrInsert(['user_id' => $uid], [
                'org_id' => $org->id, 'verified_by' => $admin->id, 'license_reference' => $d['license_reference'],
                'valid_until' => $d['valid_until'], 'revoked_at' => null, 'updated_at' => now(),
            ]);
            AuditLog::record($admin, 'pharmacist.authorize', 'user', $uid, ['valid_until' => $d['valid_until']]);
        });
        return response()->json(['authorized' => true]);
    }

    public function revokePharmacist(Request $request, string $uid): JsonResponse
    {
        $this->enabled();
        DB::transaction(function () use ($request, $uid) {
            DB::table('pharmacist_authorizations')->where('user_id', $uid)->update(['revoked_at' => now(), 'updated_at' => now()]);
            AuditLog::record($request->attributes->get('user'), 'pharmacist.revoke', 'user', $uid, []);
        });
        return response()->json(['authorized' => false]);
    }

    public function submit(Request $request): JsonResponse
    {
        $this->enabled();
        $org = $request->attributes->get('org');
        $user = $request->attributes->get('user');
        if ($org->org_type !== 'customer') {
            throw new ApiError('Prescription request is not permitted', 403);
        }
        $d = $request->validate(['listing_id' => ['required', 'integer', 'min:1'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048']]);
        $listing = DB::table('listings as l')->join('medicines as m', 'm.id', '=', 'l.medicine_id')
            ->join('organizations as s', 's.id', '=', 'l.seller_org_id')
            ->where('l.id', $d['listing_id'])->where('l.active', 1)->where('m.requires_prescription', 1)
            ->where('s.status', 'verified')->where('s.org_type', 'retailer')
            ->select('l.*')->first();
        if (!$listing || !Trade::canTrade('retailer', 'customer') || (int) $d['qty'] < (int) $listing->min_order_qty) {
            throw new ApiError('Prescription request is not permitted', 403);
        }
        $file = $d['document'];
        $mime = $file->getMimeType();
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new ApiError('Prescription request is not permitted', 400);
        }
        $raw = file_get_contents($file->getRealPath());
        if ($raw === false || strlen($raw) > 2097152 || $raw === '') {
            throw new ApiError('Prescription request is not permitted', 400);
        }
        $id = DB::table('prescription_requests')->insertGetId([
            'buyer_user_id' => $user->id, 'buyer_org_id' => $org->id,
            'seller_org_id' => $listing->seller_org_id, 'listing_id' => $listing->id,
            'requested_qty' => $d['qty'], 'encrypted_document' => Crypt::encryptString(base64_encode($raw)),
            'document_mime' => $mime,
        ]);
        return response()->json(['id' => $id, 'status' => 'pending'], 201);
    }

    private function pharmacist(Request $request, bool $lock = false): bool
    {
        $org = $request->attributes->get('org');
        $u = $request->attributes->get('user');
        if ($org->org_type !== 'retailer' || !in_array($org->business_kind, ['pharmacy', 'clinic'], true)
            || !in_array($u->role, ['owner', 'staff'], true)) {
            return false;
        }
        $q = DB::table('pharmacist_authorizations')->where('user_id', $u->id)
            ->where('org_id', $org->id)->whereNull('revoked_at')->where('valid_until', '>=', now()->toDateString());
        return ($lock ? $q->lockForUpdate()->first() : $q->first()) !== null;
    }

    public function index(Request $request): JsonResponse
    {
        $this->enabled();
        $org = $request->attributes->get('org');
        $u = $request->attributes->get('user');
        $q = DB::table('prescription_requests')->select(self::FIELDS);
        if ($org->org_type === 'customer') {
            $q->where('buyer_user_id', $u->id)->where('buyer_org_id', $org->id);
        } elseif ($this->pharmacist($request)) {
            $q->where('seller_org_id', $org->id);
        } else {
            throw new ApiError('Pharmacist is not authorized', 403);
        }
        return response()->json($q->orderByDesc('id')->limit(100)->get())->header('Cache-Control', 'no-store');
    }

    public function document(Request $request, string $rid): Response
    {
        $this->enabled();
        $org = $request->attributes->get('org');
        $u = $request->attributes->get('user');
        $r = DB::table('prescription_requests')->where('id', $rid)->first();
        if (!$r || !(((int) $r->buyer_user_id === (int) $u->id && (int) $r->buyer_org_id === (int) $org->id)
            || ((int) $r->seller_org_id === (int) $org->id && $this->pharmacist($request)))) {
            throw new ApiError('Prescription request not found', 404);
        }
        return response(base64_decode(Crypt::decryptString($r->encrypted_document), true), 200, [
            'Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="prescription-document"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function review(Request $request, string $rid): JsonResponse
    {
        $this->enabled();
        $d = $request->validate(['decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $org = $request->attributes->get('org');
        $u = $request->attributes->get('user');
        DB::transaction(function () use ($request, $rid, $d, $org, $u) {
            if (!$this->pharmacist($request, true)) {
                throw new ApiError('Pharmacist is not authorized', 403);
            }
            $r = DB::table('prescription_requests')->where('id', $rid)->where('seller_org_id', $org->id)->lockForUpdate()->first();
            if (!$r) {
                throw new ApiError('Prescription request not found', 404);
            }
            if ($r->status !== 'pending') {
                throw new ApiError('Prescription request already reviewed', 409);
            }
            DB::table('prescription_requests')->where('id', $rid)->update([
                'status' => $d['decision'], 'reviewed_by' => $u->id,
                'reviewed_at' => now(), 'encrypted_reason' => Crypt::encryptString($d['reason']),
            ]);
        });
        // Review is not authorization to dispense. Existing Rx checkout block remains intact.
        return response()->json(['id' => (int) $rid, 'status' => $d['decision'], 'dispensing_enabled' => false]);
    }
}
