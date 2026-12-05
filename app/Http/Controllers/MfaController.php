<?php

namespace App\Http\Controllers;

use App\Services\SupabaseAuth;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MfaController extends Controller
{
    private function execute(Request $request, string $action, ?string $factor = null, array $data = []): JsonResponse
    {
        if (!config('caafihub.mfa.required')) {
            throw new ApiError('MFA is not enabled', 503);
        }
        return response()->json(SupabaseAuth::mfa((string) $request->bearerToken(), $action, $factor, $data))
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->execute($request, 'list');
    }

    public function enroll(Request $request): JsonResponse
    {
        $d = $request->validate(['friendly_name' => ['required', 'string', 'max:64']]);
        return $this->execute($request, 'enroll', null, $d);
    }

    public function challenge(Request $request, string $factor): JsonResponse
    {
        return $this->execute($request, 'challenge', $factor);
    }

    public function verify(Request $request, string $factor): JsonResponse
    {
        $d = $request->validate(['challenge_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'regex:/^\d{6}$/D']]);
        return $this->execute($request, 'verify', $factor, $d);
    }

    public function remove(Request $request, string $factor): JsonResponse
    {
        return $this->execute($request, 'remove', $factor);
    }
}
