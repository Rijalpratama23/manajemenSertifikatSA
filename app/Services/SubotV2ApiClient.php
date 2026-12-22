<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SubotV2ApiClient
{
    public function __construct(
        private SubotApiTokenProvider $tokenProvider,
        private SubotV2ResponseValidator $validator
    ) {}

    public function fetchPage(string $stream, int $perPage, ?string $cursor, ?string $updatedSince, ?string $updatedUntil): array
    {
        foreach ([$updatedSince, $updatedUntil] as $timestamp) {
            if ($timestamp !== null) {
                $parsed = \App\Support\SubotV2Timestamp::parseUtc($timestamp);
                if ($parsed === null) {
                    throw new \RuntimeException('Timestamp updated_since atau updated_until harus UTC berakhiran Z.');
                }
            }
        }

        $baseUrl = rtrim((string) config('services.subot.base_url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('SUBOT_API_BASE_URL belum dikonfigurasi.');
        }

        $endpointMap = [
            'students' => '/api/v2/certificate/students',
            'enrollments' => '/api/v2/certificate/enrollments',
            'catalog/programs' => '/api/v2/certificate/catalog/programs',
            'catalog/levels' => '/api/v2/certificate/catalog/levels',
            'catalog/classes' => '/api/v2/certificate/catalog/classes',
        ];
        $endpoint = $endpointMap[$stream] ?? null;
        if ($endpoint === null) {
            throw new RuntimeException('Stream V2 tidak valid.');
        }

        $usesOAuth = $this->tokenProvider->isConfigured();
        $token = $usesOAuth
            ? $this->tokenProvider->accessToken()
            : (string) config('services.subot.api_token');
        if ($token === '') {
            throw new RuntimeException('Token API Subot belum dikonfigurasi.');
        }

        $query = ['per_page' => $perPage];
        if ($cursor !== null) {
            $query['cursor'] = $cursor;
        }
        if ($updatedSince !== null) {
            $query['updated_since'] = $updatedSince;
        }
        if ($updatedUntil !== null) {
            $query['updated_until'] = $updatedUntil;
        }

        $response = $this->requestWithRetry(
            $baseUrl.$endpoint,
            $query,
            $token,
            $usesOAuth
        );

        if (! $response->successful()) {
            throw new RuntimeException("Subot V2 API returned HTTP {$response->status()}.");
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }

        $this->validator->validate($stream, $body);

        return $body;
    }

    private function requestWithRetry(string $url, array $query, string $token, bool $usesOAuth)
    {
        $oauthRefreshed = false;

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(30)
                ->get($url, $query);

            if ($usesOAuth && $response->status() === 401 && ! $oauthRefreshed) {
                $oauthRefreshed = true;
                $this->tokenProvider->forget();
                $token = $this->tokenProvider->accessToken();
                continue;
            }

            if (in_array($response->status(), [429, 500, 502, 503, 504], true) && $attempt < 3) {
                $retryAfter = (int) $response->header('Retry-After');
                $delay = $retryAfter > 0
                    ? $retryAfter
                    : min(8, (2 ** $attempt) + random_int(0, 250) / 1000);
                usleep((int) ($delay * 1_000_000));
                continue;
            }

            return $response;
        }

        throw new RuntimeException('Subot V2 API retry limit reached.');
    }
}
