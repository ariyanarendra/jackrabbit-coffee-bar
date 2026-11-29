<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SesiKasirController extends Controller
{
    public function masuk(Request $request): RedirectResponse
    {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('cp2_auth', [
            'state' => $state,
            'verifier' => $verifier,
            'created_at' => time(),
        ]);

        return redirect()->away($this->url('auth', [
            'client_id' => config('cp2.client_id'),
            'redirect_uri' => $this->callbackUri(),
            'response_type' => 'code',
            'scope' => 'openid',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'login',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $auth = $request->session()->pull('cp2_auth');
        $state = $request->query('state');
        $code = $request->query('code');

        if (
            ! is_array($auth)
            || ! is_string($state)
            || ! hash_equals($auth['state'], $state)
            || time() - $auth['created_at'] > 600
            || ! is_string($code)
            || $code === ''
        ) {
            return to_route('cp2.home')->with('login_error', 'Login belum selesai. Silakan mulai lagi dari tombol Masuk.');
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(6)
                ->post(rtrim(config('cp2.internal_oidc'), '/').'/token', [
                    'grant_type' => 'authorization_code',
                    'client_id' => config('cp2.client_id'),
                    'redirect_uri' => $this->callbackUri(),
                    'code' => $code,
                    'code_verifier' => $auth['verifier'],
                ]);
        } catch (ConnectionException) {
            return to_route('cp2.home')->with('login_error', 'Keycloak sedang tidak dapat dihubungi.');
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            return to_route('cp2.home')->with('login_error', 'Token login belum diterima. Silakan masuk kembali.');
        }

        $request->session()->regenerate();
        $request->session()->put('cp2_token', $token);
        $request->session()->put('cp2_id_token', $response->json('id_token'));

        return to_route('cp2.home')->withHeaders(['Cache-Control' => 'no-store']);
    }

    public function sesi(Request $request): JsonResponse
    {
        $token = $request->session()->get('cp2_token');

        return response()->json(
            is_string($token) ? ['access_token' => $token] : ['detail' => 'Silakan masuk kembali.'],
            is_string($token) ? 200 : 401,
            ['Cache-Control' => 'no-store'],
        );
    }

    public function keluar(Request $request): RedirectResponse
    {
        $idToken = $request->session()->get('cp2_id_token');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (! is_string($idToken)) {
            return to_route('cp2.home');
        }

        return redirect()->away($this->url('logout', [
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => rtrim(config('cp2.web_origin'), '/').'/',
        ]));
    }

    private function callbackUri(): string
    {
        return rtrim(config('cp2.web_origin'), '/').'/cp2/callback';
    }

    /** @param array<string, string> $param */
    private function url(string $path, array $param): string
    {
        return rtrim(config('cp2.public_oidc'), '/').'/'.$path.'?'.http_build_query($param, encoding_type: PHP_QUERY_RFC3986);
    }
}
