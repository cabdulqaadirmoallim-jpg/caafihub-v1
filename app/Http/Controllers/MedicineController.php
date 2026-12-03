<?php

namespace App\Http\Controllers;

use App\Support\ApiError;
use App\Support\AuditLog;
use App\Support\Input;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MedicineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // SQLite LIKE is case-insensitive and name-ordering is binary -> ILIKE + COLLATE "C" keep parity.
        $q = Input::likeContains(Input::query($request, 'q'));
        $rows = DB::select(
            "SELECT * FROM medicines WHERE name ILIKE ? ESCAPE '\\' OR generic_name ILIKE ? ESCAPE '\\' "
            . 'ORDER BY name COLLATE "C" LIMIT 100',
            [$q, $q]
        );
        return response()->json($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $d = Input::body($request);
        $name = Input::strip(Input::str($d, 'name'));
        if ($name === '') {
            throw new ApiError('name required');
        }
        $row = [
            'name'                  => $name,
            'generic_name'          => Input::optStr($d, 'generic_name'),
            'form'                  => Input::optStr($d, 'form'),
            'strength'              => Input::optStr($d, 'strength'),
            'requires_prescription' => Input::truthy($d['requires_prescription'] ?? null) ? 1 : 0,
        ];
        try {
            $admin = $request->attributes->get('user');
            $id = DB::transaction(function () use ($row, $admin) {
                $id = DB::table('medicines')->insertGetId($row);
                AuditLog::record($admin, 'medicine.create', 'medicine', (string) $id, $row);
                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiError('medicine already exists', 409);
        }
        return response()->json(['id' => $id], 201);
    }
}
