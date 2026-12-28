<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SkillinLmsApiClient
{
    public function get(string $endpoint, array $query = [], string $accept = 'application/json'): Response
    {
        [$baseUrl, $token] = $this->credentials();
        $response = Http::accept($accept)
            ->withToken($token)
            ->timeout(30)
            ->get($baseUrl.$endpoint, $query);

        if (! $response->successful()) {
            throw new SkillinLmsApiException($response->status());
        }

        return $response;
    }

    private function credentials(): array
    {
        $baseUrl = rtrim(trim((string) config('services.lms_skillin.base_url')), '/');
        $token = trim((string) config('services.lms_skillin.api_token'));
        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('LMS_SKILLIN_API_BASE_URL dan LMS_SKILLIN_API_TOKEN harus dikonfigurasi.');
        }
        if (
            app()->environment('production')
            && parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
        ) {
            throw new RuntimeException('LMS_SKILLIN_API_BASE_URL harus menggunakan HTTPS di production.');
        }

        return [$baseUrl, $token];
    }
}
