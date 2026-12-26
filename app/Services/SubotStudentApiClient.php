<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SubotStudentApiClient
{
    public function __construct(
        private SubotApiTokenProvider $oauthTokenProvider
    ) {}

    public function syncAll(SubotStudentIntegrationService $integration): int
    {
        return $this->sync([], $integration);
    }

    public function syncByIds(array $studentIds, SubotStudentIntegrationService $integration): int
    {
        if ($studentIds === []) {
            return 0;
        }

        return $this->sync(['student_ids' => array_values(array_unique($studentIds))], $integration);
    }

    private function sync(array $filters, SubotStudentIntegrationService $integration): int
    {
        $baseUrl = rtrim((string) config('services.subot.base_url'), '/');
        $staticToken = trim((string) config('services.subot.api_token'));
        $usesOAuth = $staticToken === '' && $this->oauthTokenProvider->isConfigured();
        $token = $usesOAuth
            ? $this->oauthTokenProvider->accessToken()
            : $staticToken;

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('SUBOT_API_BASE_URL dan token API Subot harus dikonfigurasi.');
        }
        if (
            app()->environment('production')
            && parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
        ) {
            throw new RuntimeException('SUBOT_API_BASE_URL harus menggunakan HTTPS di production.');
        }

        $cursor = null;
        $seenCursors = [];
        $syncedCount = 0;
        $endpoint = $baseUrl.'/api/v1/certificate/students';

        do {
            $query = ['per_page' => 100, ...$filters];
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }

            $response = $this->requestPage($endpoint, $query, $token, $usesOAuth);

            if (! $response->successful()) {
                throw new RuntimeException(
                    "Subot student API returned HTTP {$response->status()}.",
                );
            }

            $body = $response->json();
            if (
                ! is_array($body)
                || ($body['success'] ?? false) !== true
                || ! is_array($body['data'] ?? null)
                || ! is_array($body['pagination'] ?? null)
                || ! is_bool($body['pagination']['has_more_pages'] ?? null)
            ) {
                throw new RuntimeException('Subot student API returned an invalid response shape.');
            }

            foreach ($body['data'] as $student) {
                if (! is_array($student)) {
                    throw new RuntimeException('Subot student API returned an invalid student record.');
                }

                $integration->syncStudent($student);
                $syncedCount++;
            }

            $nextCursor = $body['pagination']['next_cursor'] ?? null;
            if ($nextCursor !== null && (! is_string($nextCursor) || $nextCursor === '')) {
                throw new RuntimeException('Subot student API returned an invalid pagination cursor.');
            }
            if ($body['pagination']['has_more_pages'] !== ($nextCursor !== null)) {
                throw new RuntimeException('Subot student API returned inconsistent pagination metadata.');
            }
            if ($nextCursor !== null && isset($seenCursors[$nextCursor])) {
                throw new RuntimeException('Subot student API repeated a pagination cursor.');
            }
            if ($nextCursor !== null) {
                $seenCursors[$nextCursor] = true;
            }

            $cursor = $nextCursor;
        } while ($cursor !== null);

        return $syncedCount;
    }

    private function requestPage(string $endpoint, array $query, string $token, bool $usesOAuth)
    {
        $response = Http::acceptJson()
            ->withToken($token)
            ->timeout(30)
            ->get($endpoint, $query);

        if ($usesOAuth && $response->status() === 401) {
            $this->oauthTokenProvider->forget();
            $token = $this->oauthTokenProvider->accessToken();

            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(30)
                ->get($endpoint, $query);
        }

        if ($response->status() === 401) {
            throw new RuntimeException('Subot student API menolak bearer token (HTTP 401).');
        }

        if ($response->status() === 403) {
            throw new RuntimeException('Subot student API menolak scope bearer token (HTTP 403).');
        }

        return $response;
    }
}
