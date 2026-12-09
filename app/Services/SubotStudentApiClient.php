<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SubotStudentApiClient
{
    public function syncAll(SubotStudentIntegrationService $integration): int
    {
        $baseUrl = rtrim((string) config('services.subot.base_url'), '/');
        $token = (string) config('services.subot.api_token');

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('SUBOT_API_BASE_URL dan SUBOT_API_TOKEN harus dikonfigurasi.');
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
            $query = ['per_page' => 100];
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }

            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(30)
                ->get($endpoint, $query);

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
}
