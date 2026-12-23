<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SubotApiTokenProvider
{
    public const CACHE_KEY = 'subot.api.oauth_access_token';

    public function isConfigured(): bool
    {
        return $this->configValue('token_url') !== ''
            && $this->configValue('client_id') !== ''
            && $this->configValue('client_secret') !== '';
    }

    public function accessToken(): string
    {
        $cachedToken = Cache::get(self::CACHE_KEY);
        if (is_string($cachedToken) && $cachedToken !== '') {
            return $cachedToken;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->timeout(30)
            ->post($this->requiredConfig('token_url'), [
                'grant_type' => 'client_credentials',
                'client_id' => $this->requiredConfig('client_id'),
                'client_secret' => $this->requiredConfig('client_secret'),
                'scope' => $this->requiredConfig('scope'),
            ]);

        if ($response->status() === 401) {
            throw new RuntimeException('Subot OAuth token endpoint menolak client credentials (HTTP 401).');
        }

        if ($response->status() === 403) {
            throw new RuntimeException('Subot OAuth token endpoint menolak scope client credentials (HTTP 403).');
        }

        if (! $response->successful()) {
            throw new RuntimeException("Subot OAuth token endpoint mengembalikan HTTP {$response->status()}.");
        }

        $body = $response->json();
        $accessToken = $body['access_token'] ?? null;
        $expiresIn = $body['expires_in'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Subot OAuth token response tidak memiliki access_token yang valid.');
        }

        if (! is_int($expiresIn) || $expiresIn < 1) {
            throw new RuntimeException('Subot OAuth token response tidak memiliki expires_in yang valid.');
        }

        $cacheLifetime = max(1, $expiresIn - 60);
        Cache::put(self::CACHE_KEY, $accessToken, now()->addSeconds($cacheLifetime));

        return $accessToken;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function requiredConfig(string $key): string
    {
        $value = $this->configValue($key);

        if ($value === '') {
            throw new RuntimeException("Konfigurasi OAuth API Subot {$key} belum diatur.");
        }

        return $value;
    }

    private function configValue(string $key): string
    {
        return trim((string) config("services.subot.api_oauth.{$key}", ''));
    }
}
