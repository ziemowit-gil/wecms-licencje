<?php

namespace App\Hub;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Klient OIDC Logto (authorization code + PKCE, client_secret_basic, dane z /oidc/me). */
class Logto
{
    public static function configured(): bool
    {
        $c = config('hub.logto');

        return ($c['issuer'] ?? '') !== '' && ($c['client_id'] ?? '') !== '' && ($c['client_secret'] ?? '') !== '';
    }

    public static function passwordLoginEnabled(): bool
    {
        return ! self::configured() || (bool) config('hub.password_login', true);
    }

    /** @param array{state: string, nonce: string, verifier: string} $flow */
    public static function authorizeUrl(array $flow, string $redirectUri): string
    {
        return config('hub.logto.issuer').'/auth?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('hub.logto.client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'login',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Wymienia kod na token i zwraca dane użytkownika z /oidc/me. */
    public static function user(string $code, string $verifier, string $redirectUri): array
    {
        $c = config('hub.logto');
        $token = Http::asForm()->timeout($c['timeout'])->acceptJson()
            ->withBasicAuth(rawurlencode($c['client_id']), rawurlencode($c['client_secret']))
            ->post($c['issuer'].'/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $verifier,
                'client_id' => $c['client_id'],
            ]);
        if (! $token->successful() || ! $token->json('access_token')) {
            throw new RuntimeException('Logto odrzuciło kod logowania (HTTP '.$token->status().').');
        }

        $me = Http::timeout($c['timeout'])->acceptJson()->withToken($token->json('access_token'))->get($c['issuer'].'/me');
        if (! $me->successful() || ! $me->json('sub')) {
            throw new RuntimeException('Nie udało się pobrać danych konta z Logto (HTTP '.$me->status().').');
        }

        return $me->json();
    }
}
