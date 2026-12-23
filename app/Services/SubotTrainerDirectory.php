<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SubotTrainerDirectory
{
    public function __construct(private SubotApiTokenProvider $oauthTokenProvider) {}

    public function availableTrainers(): Collection
    {
        $body = $this->request('trainers')->json();
        if (
            ! is_array($body)
            || ($body['success'] ?? false) !== true
            || ! is_array($body['data']['items'] ?? null)
        ) {
            throw new RuntimeException('Subot trainer API mengembalikan format respons yang tidak valid.');
        }

        $items = $body['data']['items'];
        return collect($items)->map(function (mixed $trainer): array {
            if (
                ! is_array($trainer)
                || ! (is_int($trainer['id'] ?? null)
                    || (is_string($trainer['id'] ?? null) && ctype_digit($trainer['id'])))
                || ! is_string($trainer['nama'] ?? null)
                || trim($trainer['nama']) === ''
            ) {
                throw new RuntimeException('Subot trainer API mengembalikan data trainer yang tidak valid.');
            }

            return [
                'id' => (int) $trainer['id'],
                'nama' => trim($trainer['nama']),
            ];
        });
    }

    public function findForIssuance(int $trainerId): ?object
    {
        $trainer = $this->availableTrainers()->first(
            fn (array $candidate) => $candidate['id'] === $trainerId,
        );

        return $trainer ? (object) $trainer : null;
    }

    public function snapshotSignature(object $trainer): string
    {
        $trainerId = filter_var($trainer->id ?? null, FILTER_VALIDATE_INT);
        if (! $trainerId || $trainerId < 1) {
            throw new RuntimeException('ID trainer untuk mengambil tanda tangan tidak valid.');
        }

        $response = $this->request("trainers/{$trainerId}/signature", false);
        $mime = strtolower(trim(explode(';', $response->header('Content-Type', ''))[0]));
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw new RuntimeException('Subot trainer API mengembalikan tanda tangan dengan format yang tidak didukung.');
        }

        $contents = $response->body();
        if ($contents === '') {
            throw new RuntimeException('Berkas tanda tangan trainer dari Manajemen Subot kosong.');
        }

        $extension = $mime === 'image/png' ? 'png' : 'jpg';
        $snapshotPath = sprintf(
            'certificate-trainer-signatures/%d-%s.%s',
            $trainerId,
            bin2hex(random_bytes(12)),
            $extension,
        );

        if (! Storage::disk('local')->put($snapshotPath, $contents)) {
            throw new RuntimeException('Berkas tanda tangan trainer gagal disimpan untuk sertifikat.');
        }

        return $snapshotPath;
    }

    public function signatureDataUri(string $snapshotPath): string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($snapshotPath)) {
            throw new RuntimeException('Berkas tanda tangan untuk sertifikat tidak ditemukan.');
        }

        $mime = $disk->mimeType($snapshotPath);
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw new RuntimeException('Berkas tanda tangan sertifikat harus berupa JPG atau PNG.');
        }

        return sprintf('data:%s;base64,%s', $mime, base64_encode($disk->get($snapshotPath)));
    }

    private function request(string $resource, bool $expectJson = true): Response
    {
        $baseUrl = rtrim((string) config('services.subot.base_url'), '/');
        $staticToken = trim((string) config('services.subot.api_token', ''));
        $usesOAuth = $staticToken === '' && $this->oauthTokenProvider->isConfigured();
        $token = $usesOAuth
            ? $this->oauthTokenProvider->accessToken()
            : $staticToken;
        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('SUBOT_API_BASE_URL dan token API Subot harus dikonfigurasi untuk mengambil trainer.');
        }
        if (app()->environment('production') && parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('SUBOT_API_BASE_URL harus menggunakan HTTPS di production.');
        }

        $endpoint = $baseUrl.'/api/v1/certificate/'.$resource;
        $response = $this->sendRequest($endpoint, $token, $expectJson);
        if ($usesOAuth && $response->status() === 401) {
            $this->oauthTokenProvider->forget();
            $token = $this->oauthTokenProvider->accessToken();
            $response = $this->sendRequest($endpoint, $token, $expectJson);
        }
        if ($response->status() === 401) {
            throw new RuntimeException('Subot trainer API menolak bearer token (HTTP 401).');
        }
        if ($response->status() === 403) {
            throw new RuntimeException('Subot trainer API menolak scope bearer token (HTTP 403).');
        }
        if (! $response->successful()) {
            throw new RuntimeException("Subot trainer API mengembalikan HTTP {$response->status()}.");
        }

        return $response;
    }

    private function sendRequest(string $endpoint, string $token, bool $expectJson): Response
    {
        $request = Http::withToken($token)->timeout(30);
        $request = $expectJson
            ? $request->acceptJson()
            : $request->accept('image/jpeg,image/png');

        return $request->get($endpoint);
    }
}
