<?php

namespace App\Services;

use League\OAuth2\Client\Provider\GenericProvider;
use RuntimeException;

class SubotSsoProvider
{
    public function provider(): GenericProvider
    {
        return new GenericProvider([
            'clientId' => $this->requiredConfig('client_id'),
            'clientSecret' => '',
            'redirectUri' => $this->redirectUri(),
            'urlAuthorize' => $this->requiredConfig('authorization_url'),
            'urlAccessToken' => $this->requiredConfig('token_url'),
            'urlResourceOwnerDetails' => $this->requiredConfig('identity_url'),
            'scopes' => [$this->scope()],
            'scopeSeparator' => ' ',
            'responseResourceOwnerId' => 'data',
            'pkceMethod' => GenericProvider::PKCE_METHOD_S256,
        ]);
    }

    public function redirectUri(): string
    {
        return $this->requiredConfig('redirect_uri');
    }

    public function issuer(): string
    {
        return $this->requiredConfig('issuer');
    }

    public function scope(): string
    {
        return $this->requiredConfig('scope');
    }

    private function requiredConfig(string $key): string
    {
        $value = trim((string) config("services.subot.sso.{$key}", ''));

        if ($value === '') {
            throw new RuntimeException("Konfigurasi SSO Subot {$key} belum diatur.");
        }

        return $value;
    }
}
