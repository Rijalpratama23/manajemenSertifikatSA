<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SubotAdminIdentityMapping;
use App\Services\SubotSsoProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use Mockery;
use Tests\TestCase;

class SubotSsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sso_redirect_generates_state_and_s256_pkce(): void
    {
        $provider = Mockery::mock(GenericProvider::class);
        $provider->shouldReceive('getAuthorizationUrl')
            ->once()
            ->with(Mockery::on(fn (array $options): bool => $options['state'] !== ''
                && $options['scope'] === ['sso:profile']
                && $options['redirect_uri'] === 'http://localhost/auth/subot/callback'
            ))
            ->andReturn('https://subot.test/oauth/authorize?code_challenge_method=S256');
        $provider->shouldReceive('getPkceCode')->once()->andReturn(str_repeat('A', 64));

        $service = Mockery::mock(SubotSsoProvider::class);
        $service->shouldReceive('provider')->once()->andReturn($provider);
        $service->shouldReceive('scope')->once()->andReturn('sso:profile');
        $service->shouldReceive('redirectUri')->once()->andReturn('http://localhost/auth/subot/callback');
        app()->instance(SubotSsoProvider::class, $service);

        $this->get(route('subot.sso.redirect'))
            ->assertRedirect('https://subot.test/oauth/authorize?code_challenge_method=S256')
            ->assertSessionHas('subot_sso.state')
            ->assertSessionHas('subot_sso.code_verifier', str_repeat('A', 64));
    }

    public function test_provider_requests_s256_pkce(): void
    {
        config([
            'services.subot.sso.client_id' => 'sso-client',
            'services.subot.sso.redirect_uri' => 'http://localhost/auth/subot/callback',
            'services.subot.sso.authorization_url' => 'https://subot.test/oauth/authorize',
            'services.subot.sso.token_url' => 'https://subot.test/oauth/token',
            'services.subot.sso.identity_url' => 'https://subot.test/api/v1/certificate/me',
            'services.subot.sso.scope' => 'sso:profile',
        ]);

        $provider = app(SubotSsoProvider::class)->provider();
        $url = $provider->getAuthorizationUrl([
            'state' => 'test-state',
            'scope' => ['sso:profile'],
            'redirect_uri' => 'http://localhost/auth/subot/callback',
        ]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $query['code_challenge']);
    }

    public function test_callback_rejects_missing_code(): void
    {
        $this->withSession([
            'subot_sso.state' => 'test-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ])
            ->get(route('subot.sso.callback', ['state' => 'test-state']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('auth_notice.type', 'error');
    }

    public function test_callback_rejects_wrong_state(): void
    {
        $this->withSession([
            'subot_sso.state' => 'expected-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ])
            ->get(route('subot.sso.callback', [
                'state' => 'wrong-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('auth_notice.type', 'error');
    }

    public function test_callback_rejects_invalid_identity(): void
    {
        $provider = $this->mockSuccessfulProvider(
            new GenericResourceOwner(['data' => []], 'data')
        );
        $this->bindSsoProvider($provider);

        $this->withSession([
            'subot_sso.state' => 'test-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ])
            ->get(route('subot.sso.callback', [
                'state' => 'test-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('auth_notice.type', 'error');
    }

    public function test_callback_rejects_identity_without_mapping(): void
    {
        $provider = $this->mockSuccessfulProvider(
            new GenericResourceOwner(['data' => ['sub' => '731']], 'data')
        );
        $this->bindSsoProvider($provider);

        $this->withSession([
            'subot_sso.state' => 'test-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ])
            ->get(route('subot.sso.callback', [
                'state' => 'test-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('auth_notice.type', 'error');
    }

    public function test_callback_requires_exact_subject_match(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Exact Subject Admin',
            'username' => 'exact-subject-admin',
            'password_hash' => 'password',
        ]);
        SubotAdminIdentityMapping::query()->create([
            'issuer' => 'https://subot.test',
            'subject' => '731',
            'admin_id' => $admin->getKey(),
        ]);

        $provider = $this->mockSuccessfulProvider(
            new GenericResourceOwner(['data' => ['sub' => '731 ']], 'data')
        );
        $this->bindSsoProvider($provider);

        $this->withSession([
            'subot_sso.state' => 'test-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ])
            ->get(route('subot.sso.callback', [
                'state' => 'test-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('auth_notice.type', 'error');
    }

    public function test_callback_logs_in_mapped_admin_and_regenerates_session(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Mapped Admin',
            'username' => 'mapped-admin',
            'password_hash' => 'password',
        ]);
        SubotAdminIdentityMapping::query()->create([
            'issuer' => 'https://subot.test',
            'subject' => '731',
            'admin_id' => $admin->getKey(),
        ]);

        $provider = $this->mockSuccessfulProvider(
            new GenericResourceOwner(['data' => ['sub' => '731']], 'data')
        );
        $this->bindSsoProvider($provider);

        $this->withSession([
            'subot_sso.state' => 'test-state',
            'subot_sso.code_verifier' => str_repeat('A', 64),
        ]);
        $sessionIdBefore = app('session')->getId();

        $this->get(route('subot.sso.callback', [
            'state' => 'test-state',
            'code' => 'authorization-code',
        ]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionMissing('subot_sso.state')
            ->assertSessionMissing('subot_sso.code_verifier');

        $this->assertAuthenticated('web');
        $this->assertNotSame($sessionIdBefore, app('session')->getId());
    }

    private function mockSuccessfulProvider(GenericResourceOwner $owner): GenericProvider
    {
        $provider = Mockery::mock(GenericProvider::class);
        $provider->shouldReceive('setPkceCode')
            ->once()
            ->with(str_repeat('A', 64));
        $provider->shouldReceive('getAccessToken')
            ->once()
            ->with('authorization_code', Mockery::on(fn (array $options): bool => $options['code'] === 'authorization-code'
                && $options['redirect_uri'] === 'http://localhost/auth/subot/callback'
            ))
            ->andReturn(new AccessToken([
                'access_token' => 'test-access-token',
                'expires_in' => 3600,
            ]));
        $provider->shouldReceive('getResourceOwner')
            ->once()
            ->andReturn($owner);

        return $provider;
    }

    private function bindSsoProvider(GenericProvider $provider): void
    {
        $service = Mockery::mock(SubotSsoProvider::class);
        $service->shouldReceive('provider')->once()->andReturn($provider);
        $service->shouldReceive('redirectUri')->once()->andReturn('http://localhost/auth/subot/callback');
        $service->shouldReceive('issuer')->zeroOrMoreTimes()->andReturn('https://subot.test');
        app()->instance(SubotSsoProvider::class, $service);
    }
}
