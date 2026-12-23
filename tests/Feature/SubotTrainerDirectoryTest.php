<?php

namespace Tests\Feature;

use App\Services\SubotTrainerDirectory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubotTrainerDirectoryTest extends TestCase
{
    public function test_it_loads_trainers_and_snapshots_the_signature_from_the_authenticated_subot_api(): void
    {
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-api-token',
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
        ]);
        Storage::fake('local');
        $signature = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4sAAAAASUVORK5CYII=');
        Http::fake([
            'https://subot.test/api/v1/certificate/trainers' => Http::response([
                'success' => true,
                'data' => [
                    'items' => [
                        ['id' => 17, 'nama' => 'Trainer Test'],
                    ],
                ],
            ]),
            'https://subot.test/api/v1/certificate/trainers/17/signature' => Http::response(
                $signature,
                200,
                ['Content-Type' => 'image/png'],
            ),
        ]);

        $directory = app(SubotTrainerDirectory::class);
        $this->assertSame(
            [['id' => 17, 'nama' => 'Trainer Test']],
            $directory->availableTrainers()->all(),
        );
        $trainer = $directory->findForIssuance(17);
        $this->assertNotNull($trainer);

        $snapshotPath = $directory->snapshotSignature($trainer);

        Storage::disk('local')->assertExists($snapshotPath);
        $this->assertStringStartsWith('data:image/png;base64,', $directory->signatureDataUri($snapshotPath));
        Http::assertSent(fn (HttpRequest $request) => (
            $request->hasHeader('Authorization', 'Bearer test-api-token')
            && in_array($request->url(), [
                'https://subot.test/api/v1/certificate/trainers',
                'https://subot.test/api/v1/certificate/trainers/17/signature',
            ], true)
        ));
    }

    public function test_it_rejects_an_invalid_trainer_api_response(): void
    {
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-api-token',
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
        ]);
        Http::fake([
            'https://subot.test/api/v1/certificate/trainers' => Http::response([
                'success' => true,
                'data' => ['items' => [['id' => 17]]],
            ]),
        ]);

        $this->expectException(\RuntimeException::class);
        app(SubotTrainerDirectory::class)->availableTrainers();
    }

    public function test_it_prefers_the_configured_static_token_over_oauth_for_the_trainer_api(): void
    {
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-api-token',
            'services.subot.api_oauth.token_url' => 'https://subot.test/oauth/token',
            'services.subot.api_oauth.client_id' => 'test-client',
            'services.subot.api_oauth.client_secret' => 'test-secret',
        ]);
        Http::fake([
            'https://subot.test/api/v1/certificate/trainers' => Http::response([
                'success' => true,
                'data' => ['items' => [['id' => 17, 'nama' => 'Trainer Test']]],
            ]),
        ]);

        $trainers = app(SubotTrainerDirectory::class)->availableTrainers();

        $this->assertSame([['id' => 17, 'nama' => 'Trainer Test']], $trainers->all());
        Http::assertSent(fn (HttpRequest $request) => (
            $request->url() === 'https://subot.test/api/v1/certificate/trainers'
            && $request->hasHeader('Authorization', 'Bearer test-api-token')
        ));
        Http::assertNotSent(fn (HttpRequest $request) => $request->url() === 'https://subot.test/oauth/token');
    }
}
