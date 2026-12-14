<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class VerifikasiAkses
{
    public function handle(Request $request, Closure $next, string $scopeWajib, ?string $akunWajib = null): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return $this->tolak($request, 401, 'Autentikasi diperlukan', 'Sertakan access token untuk mengakses layanan ini.', 'Bearer realm="jackrabbit"');
        }

        $url = config('oidc.introspection_url');
        $client = config('oidc.client_id');
        $secret = config('oidc.client_secret');

        if (! $url || ! $secret) {
            return $this->tolak($request, 503, 'Autentikasi tidak tersedia', 'Konfigurasi layanan autentikasi belum lengkap.');
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(4)
                ->withBasicAuth($client, $secret)
                ->post($url, ['token' => $token, 'token_type_hint' => 'access_token']);
        } catch (ConnectionException) {
            return $this->tolak($request, 503, 'Autentikasi tidak tersedia', 'Layanan autentikasi sedang tidak dapat dihubungi.');
        }

        if (! $response->successful()) {
            return $this->tolak($request, 503, 'Autentikasi tidak tersedia', 'Layanan autentikasi tidak dapat memeriksa token.');
        }

        $klaim = $response->json();

        if (
            ($klaim['active'] ?? false) !== true
            || ($klaim['iss'] ?? null) !== config('oidc.issuer')
            || ! in_array(config('oidc.audience'), (array) ($klaim['aud'] ?? []), true)
            || ($klaim['typ'] ?? null) !== 'Bearer'
            || ! is_int($klaim['exp'] ?? null)
            || $klaim['exp'] <= time()
        ) {
            return $this->tolak($request, 401, 'Token tidak valid', 'Sesi tidak valid atau sudah kedaluwarsa. Silakan masuk kembali.', 'Bearer error="invalid_token"');
        }

        $scope = $klaim['scope'] ?? '';

        if (! is_string($scope) || ! in_array($scopeWajib, explode(' ', $scope), true)) {
            return $this->tolak($request, 403, 'Akses ditolak', 'Peran ini tidak memiliki izin untuk menjalankan operasi tersebut.',
                'Bearer error="insufficient_scope", scope="'.$scopeWajib.'"');
        }

        $request->attributes->set('oidc_client', $klaim['azp'] ?? null);

        $username = $klaim['preferred_username'] ?? $klaim['username'] ?? null;
        if ($akunWajib === 'kasir' && (
            ($klaim['azp'] ?? null) !== 'jackrabbit-web'
            || ! is_string($username)
            || $username === ''
            || str_starts_with($username, 'service-account-')
        )) {
            return $this->tolak($request, 403, 'Akses ditolak', 'Operasi ini memerlukan akun Kasir di ruang kerja Jackrabbit.');
        }

        if ($scopeWajib === 'operasional:tulis' || $akunWajib === 'kasir') {
            $klien = $klaim['azp'] ?? $klaim['client_id'] ?? null;
            $sub = $klaim['sub'] ?? null;

            $pelaku = match (true) {
                is_string($username) && $username !== '' && ! str_starts_with($username, 'service-account-') => $username,
                is_string($klien) && $klien !== '' && is_string($username) && str_starts_with($username, 'service-account-') => 'klien:'.$klien,
                is_string($sub) && $sub !== '' => 'sub:'.$sub,
                is_string($klien) && $klien !== '' => 'klien:'.$klien,
                default => null,
            };

            if ($pelaku === null) {
                return $this->tolak($request, 401, 'Token tidak valid', 'Identitas pelaku tidak tersedia.', 'Bearer error="invalid_token"');
            }

            $request->attributes->set('oidc_pelaku', $pelaku);
        }

        return $next($request);
    }

    private function tolak(
        Request $request,
        int $status,
        string $judul,
        string $detail,
        ?string $tantangan = null,
    ): Response {
        $headers = ['Content-Type' => 'application/problem+json'];

        if ($tantangan !== null) {
            $headers['WWW-Authenticate'] = $tantangan;
        }

        return response()->json([
            'type' => 'about:blank',
            'title' => $judul,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getPathInfo(),
        ], $status, $headers);
    }
}
