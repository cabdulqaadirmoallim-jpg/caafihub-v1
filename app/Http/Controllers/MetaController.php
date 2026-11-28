<?php

namespace App\Http\Controllers;

use App\Services\Trade;
use Illuminate\Http\JsonResponse;

/** Public, read-only helpers for the sign-up UI. */
class MetaController extends Controller
{
    /** Org types that can register right now (= register()'s own rule: part of an enabled trade). */
    public function orgTypes(): JsonResponse
    {
        $active = Trade::activeTypes();
        return response()->json([
            'org_types' => array_values(array_filter(Trade::ORG_TYPES, fn ($t) => in_array($t, $active, true))),
            'business_kinds' => Trade::BUSINESS_KINDS,
        ]);
    }
}
