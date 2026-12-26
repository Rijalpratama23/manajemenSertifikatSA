<?php

namespace Tests\Feature;

use App\Services\SubotApiTokenProvider;
use App\Services\SubotStudentApiClient;
use App\Services\SubotStudentIntegrationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SubotApiOAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => '',
            'services.subot.api_oauth.token_url' => 'https://subot.test/oauth/token',
            'services.subot.api_oauth.client_id' => 'api-client',
            'services.subot.api_oauth.client_secret' => 'api-secret',
            'services.subot.api_oauth.scope' => 'certificate:students:read certificate:catalog:read',
        ]);
    }

    public function test_client_credentials_token_is_cached_and_uses_expected_scope(): void
    {
        Http::fake([
            'https://subot.test/oauth/token' => Http::response([
                'access_token' => 'oauth-access-token',
                'expires_in' => 3600,
            ]),
        ]);

        $provider = app(SubotApiTokenProvider::class);

        $this->assertSame('oauth-access-token', $provider->accessToken());
        $this->assertSame('oauth-access-token', $provider->accessToken());
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://subot.test/oauth/token'
            && $request->data()['grant_type'] === 'client_credentials'
            && $request->data()['scope'] === 'certificate:students:read certificate:catalog:read'
        );
    }

    public function test_expired_cached_token_is_refetched(): void
    {
        Cache::put(SubotApiTokenProvider::CACHE_KEY, 'expired-token', now()->subSecond());
        Http::fake([
            'https://subot.test/oauth/token' => Http::response([
                'access_token' => 'fresh-token',
                'expires_in' => 3600,
            ]),
        ]);

        $this->assertSame('fresh-token', app(SubotApiTokenProvider::class)->accessToken());
        Http::assertSentCount(1);
    }

    public function test_token_endpoint_rejects_401_and_403_clearly(): void
    {
        Http::fakeSequence('https://subot.test/oauth/token')
            ->push([], 401)
            ->push([], 403);

        try {
            app(SubotApiTokenProvider::class)->accessToken();
            $this->fail('HTTP 401 should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 401', $exception->getMessage());
        }

        try {
            app(SubotApiTokenProvider::class)->accessToken();
            $this->fail('HTTP 403 should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP 403', $exception->getMessage());
        }
    }

    public function test_student_api_uses_oauth_token_and_expected_scope(): void
    {
        Http::fake([
            'https://subot.test/oauth/token' => Http::response([
                'access_token' => 'oauth-access-token',
                'expires_in' => 3600,
            ]),
            'https://subot.test/api/v1/certificate/students*' => Http::response([
                'success' => true,
                'data' => [],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $integration = \Mockery::mock(SubotStudentIntegrationService::class);
        $count = app(SubotStudentApiClient::class)->syncAll($integration);

        $this->assertSame(0, $count);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://subot.test/api/v1/certificate/students?per_page=100'
            && $request->hasHeader('Authorization', 'Bearer oauth-access-token')
        );
    }

    public function test_student_api_prefers_static_token_when_oauth_is_also_configured(): void
    {
        config(['services.subot.api_token' => 'static-api-token']);
        Http::fake([
            'https://subot.test/api/v1/certificate/students*' => Http::response([
                'success' => true,
                'data' => [],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $integration = \Mockery::mock(SubotStudentIntegrationService::class);
        $count = app(SubotStudentApiClient::class)->syncAll($integration);

        $this->assertSame(0, $count);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://subot.test/api/v1/certificate/students?per_page=100'
            && $request->hasHeader('Authorization', 'Bearer static-api-token')
        );
    }

    public function test_student_api_retries_once_after_oauth_token_expiry(): void
    {
        Http::fakeSequence('https://subot.test/oauth/token')
            ->push([
                'access_token' => 'expired-token',
                'expires_in' => 3600,
            ], 200)
            ->push([
                'access_token' => 'fresh-token',
                'expires_in' => 3600,
            ], 200);
        Http::fakeSequence('https://subot.test/api/v1/certificate/students*')
            ->push([], 401)
            ->push([
                'success' => true,
                'data' => [],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ], 200);

        $integration = \Mockery::mock(SubotStudentIntegrationService::class);
        $count = app(SubotStudentApiClient::class)->syncAll($integration);

        $this->assertSame(0, $count);
        Http::assertSentCount(4);
    }

    public function test_student_api_without_any_token_is_rejected(): void
    {
        config([
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
            'services.subot.api_token' => '',
        ]);

        $this->expectException(RuntimeException::class);
        app(SubotStudentApiClient::class)->syncAll(
            \Mockery::mock(SubotStudentIntegrationService::class)
        );
    }
}
