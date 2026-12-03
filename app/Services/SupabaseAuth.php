<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal server-side Supabase Auth client. Never uses a service-role key.
 * Supabase Auth is the identity provider; CaafiHub's database remains authoritative
 * for organizations, roles, verification, and marketplace permissions.
 */
class SupabaseAuth
{
    private function baseUrl(): string
    {
        $url = rtrim((string) config('services.supabase.url'), '/');
        if ($url === '') {
            throw new RuntimeException('Supabase Auth is not configured');
        }
        return $url . '/auth/v1';
    }

    private function client(): PendingRequest
    {
        $key = (string) config('services.supabase.publishable_key');
        if ($key === '') {
            throw new RuntimeException('Supabase Auth is not configured');
        }

        return Http::acceptJson()
            ->asJson()
            ->withHeaders(['apikey' => $key])
            ->timeout(10)
            ->connectTimeout(5);
    }

    public function signUp(string $email, string $password): array
    {
        $response = $this->client()->post($this->baseUrl() . '/signup', [
            'email' => $email,
            'password' => $password,
        ]);

        if (!$response->successful()) {
            throw new RuntimeException('Supabase sign-up failed: ' . $this->safeError($response->json()));
        }

        return $response->json() ?? [];
    }

    public function signIn(string $email, string $password): array
    {
        $response = $this->client()->post($this->baseUrl() . '/token?grant_type=password', [
            'email' => $email,
            'password' => $password,
        ]);

        if (!$response->successful()) {
            throw new RuntimeException('Invalid email or password');
        }

        return $response->json() ?? [];
    }

    /** Validate the bearer token with Supabase Auth, not by trusting its decoded claims. */
    public function user(string $accessToken): array
    {
        $response = $this->client()
            ->withToken($accessToken)
            ->get($this->baseUrl() . '/user');

        if (!$response->successful()) {
            throw new RuntimeException('Invalid or expired token');
        }

        return $response->json() ?? [];
    }

    private function safeError(mixed $body): string
    {
        if (!is_array($body)) {
            return 'request rejected';
        }
        $message = $body['msg'] ?? $body['message'] ?? $body['error_description'] ?? $body['error'] ?? 'request rejected';
        return is_string($message) ? mb_substr($message, 0, 180) : 'request rejected';
    }
}
