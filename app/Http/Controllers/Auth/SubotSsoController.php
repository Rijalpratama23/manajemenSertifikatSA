<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SubotAdminIdentityMapping;
use App\Services\SubotSsoProvider;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use UnexpectedValueException;

class SubotSsoController extends Controller
{
    private const STATE_SESSION_KEY = 'subot_sso.state';

    private const VERIFIER_SESSION_KEY = 'subot_sso.code_verifier';

    public function redirect(Request $request, SubotSsoProvider $providerService): RedirectResponse
    {
        $provider = $providerService->provider();
        $state = bin2hex(random_bytes(32));
        $authorizationUrl = $provider->getAuthorizationUrl([
            'state' => $state,
            'scope' => [$providerService->scope()],
            'redirect_uri' => $providerService->redirectUri(),
        ]);

        $request->session()->put(self::STATE_SESSION_KEY, $state);
        $request->session()->put(self::VERIFIER_SESSION_KEY, $provider->getPkceCode());

        return redirect()->away($authorizationUrl);
    }

    public function callback(Request $request, SubotSsoProvider $providerService): RedirectResponse
    {
        $expectedState = $request->session()->pull(self::STATE_SESSION_KEY);
        $codeVerifier = $request->session()->pull(self::VERIFIER_SESSION_KEY);
        $providedState = $request->query('state');
        $code = $request->query('code');

        if (
            ! is_string($expectedState)
            || $expectedState === ''
            || ! is_string($providedState)
            || ! hash_equals($expectedState, $providedState)
        ) {
            return $this->reject('State SSO tidak valid.');
        }

        if (! is_string($code) || $code === '') {
            return $this->reject('Authorization code SSO tidak tersedia.');
        }

        if (! is_string($codeVerifier) || $codeVerifier === '') {
            return $this->reject('Sesi PKCE SSO tidak valid.');
        }

        try {
            $provider = $providerService->provider();
            $provider->setPkceCode($codeVerifier);
            $token = $provider->getAccessToken('authorization_code', [
                'code' => $code,
                'redirect_uri' => $providerService->redirectUri(),
            ]);
            $identity = $provider->getResourceOwner($token)->toArray();
        } catch (IdentityProviderException|UnexpectedValueException|GuzzleException) {
            return $this->reject('Token atau identitas SSO tidak valid.');
        }

        $subject = $identity['data']['sub'] ?? null;
        if (! is_string($subject) || $subject === '') {
            return $this->reject('Identitas SSO tidak valid.');
        }

        $issuer = $providerService->issuer();
        $mapping = SubotAdminIdentityMapping::query()
            ->with('admin')
            ->get()
            ->first(fn (SubotAdminIdentityMapping $mapping): bool => $mapping->issuer === $issuer
                && $mapping->subject === $subject
            );

        if ($mapping === null || $mapping->admin === null) {
            return $this->reject('Akun SSO belum dipetakan ke admin lokal.');
        }

        Auth::guard('web')->login($mapping->admin);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'))
            ->with('auth_notice', [
                'type' => 'success',
                'message' => 'Login SSO berhasil. Selamat datang kembali.',
            ]);
    }

    private function reject(string $message): RedirectResponse
    {
        return redirect()->route('login')
            ->with('auth_notice', [
                'type' => 'error',
                'message' => $message,
            ]);
    }
}
