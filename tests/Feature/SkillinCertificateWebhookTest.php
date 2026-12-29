<?php

namespace Tests\Feature;

use App\Models\JenisSertifikat;
use App\Models\Peserta;
use Database\Seeders\JenisSertifikatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillinCertificateWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-skillin-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.lms_skillin.webhook_secret' => self::SECRET,
            'services.lms_skillin.webhook_timestamp_tolerance' => 300,
        ]);
        $this->seed(JenisSertifikatSeeder::class);
    }

    public function test_signed_certificate_event_creates_a_program_participant_and_certificate(): void
    {
        $payload = $this->certificateIssuedPayload();

        $this->sendWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('received', true)
            ->assertJsonPath('duplicate', false);

        $participant = Peserta::query()->where('lms_skillin_user_id', 551)->firstOrFail();
        $this->assertDatabaseHas('skillin_programs', [
            'external_program_id' => 701,
            'name' => 'Program Realtime Skillin',
            'has_template' => true,
        ]);
        $this->assertDatabaseHas('skillin_certificates', [
            'external_certificate_id' => 901,
            'id_peserta' => $participant->id_peserta,
            'issued_at' => '2026-12-29 00:00:00',
        ]);
        $this->assertDatabaseHas('skillin_certificate_webhook_events', [
            'event_id' => $payload['event_id'],
            'event_type' => 'certificate.issued',
        ]);
        $this->assertDatabaseHas('peserta_jenis_sertifikat', [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => JenisSertifikat::query()->where('kode', 'SKILLIN')->value('id_jenis'),
        ]);
    }

    public function test_replayed_event_is_acknowledged_without_creating_duplicate_records(): void
    {
        $payload = $this->certificateIssuedPayload();

        $this->sendWebhook($payload)->assertAccepted()->assertJsonPath('duplicate', false);
        $this->sendWebhook($payload)->assertAccepted()->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('skillin_certificate_webhook_events', 1);
        $this->assertDatabaseCount('skillin_certificates', 1);
        $this->assertDatabaseCount('peserta', 1);
    }

    public function test_webhook_rejects_invalid_signatures_and_expired_timestamps(): void
    {
        $payload = $this->certificateIssuedPayload();
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;

        $this->call('POST', '/api/integrations/skillin/certificates', [], [], [], [
            'HTTP_X_SKILLIN_TIMESTAMP' => $timestamp,
            'HTTP_X_SKILLIN_SIGNATURE' => 'sha256='.str_repeat('0', 64),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body)->assertUnauthorized();

        $this->sendWebhook($payload, now()->subMinutes(10)->timestamp)->assertUnauthorized();
        $this->assertDatabaseCount('skillin_certificate_webhook_events', 0);
    }

    public function test_webhook_reports_missing_configuration_and_invalid_certificate_data(): void
    {
        config(['services.lms_skillin.webhook_secret' => '']);
        $this->sendWebhook($this->certificateIssuedPayload())->assertServiceUnavailable();

        config(['services.lms_skillin.webhook_secret' => self::SECRET]);
        $payload = $this->certificateIssuedPayload();
        $payload['data']['email'] = 'not-an-email';

        $this->sendWebhook($payload)->assertUnprocessable();
        $this->assertDatabaseCount('skillin_certificate_webhook_events', 0);
    }

    private function sendWebhook(array $payload, ?int $timestamp = null)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) ($timestamp ?? now()->timestamp);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET);

        return $this->call('POST', '/api/integrations/skillin/certificates', [], [], [], [
            'HTTP_X_SKILLIN_TIMESTAMP' => $timestamp,
            'HTTP_X_SKILLIN_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body);
    }

    private function certificateIssuedPayload(): array
    {
        return [
            'event_id' => '550e8400-e29b-41d4-a716-446655440000',
            'event' => 'certificate.issued',
            'occurred_at' => now()->toIso8601String(),
            'data' => [
                'certificate_id' => 901,
                'student_id' => 551,
                'student_name' => 'Peserta Realtime',
                'email' => 'peserta@example.test',
                'program_id' => 701,
                'program_name' => 'Program Realtime Skillin',
                'issued_at' => '2026-12-29',
            ],
        ];
    }
}
