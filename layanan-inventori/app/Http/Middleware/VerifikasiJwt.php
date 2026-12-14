<?php

namespace App\Http\Middleware;

use Closure;
use Exception;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use TypeError;
use UnexpectedValueException;
use ValueError;

class VerifikasiJwt
{
    private const PERAN_PEGAWAI = ['kasir', 'pemilik', 'petugas-operasional'];

    public function handle(
        Request $request,
        Closure $next,
        ?string $scopeWajib = null,
        ?string $peranWajib = null,
    ): Response {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return $this->tolak(
                $request,
                401,
                'Autentikasi diperlukan',
                'Sertakan access token pada header Authorization.',
                'Bearer realm="jackrabbit"',
            );
        }

        $leewayAwal = JWT::$leeway;

        try {
            JWT::$leeway = (int) config('oidc.leeway');
            $klaim = JWT::decode($token, JWK::parseKeySet($this->jwks(), 'RS256'));
        } catch (Exception|TypeError|ValueError) {
            return $this->tokenTidakValid($request);
        } finally {
            JWT::$leeway = $leewayAwal;
        }

        $klien = $klaim->azp ?? null;

        if (
            ($klaim->iss ?? null) !== config('oidc.issuer')
            || ! in_array(config('oidc.audience'), (array) ($klaim->aud ?? []), true)
            || ! is_int($klaim->exp ?? null)
            || ! is_string($klien)
            || $klien === ''
        ) {
            return $this->tokenTidakValid($request);
        }

        $scopeToken = $klaim->scope ?? '';
        $daftarScope = is_string($scopeToken) ? explode(' ', $scopeToken) : [];

        if ($scopeWajib !== null && ! in_array($scopeWajib, $daftarScope, true)) {
            return $this->tolak(
                $request,
                403,
                'Akses ditolak',
                'Access token tidak memiliki scope yang diperlukan.',
                'Bearer error="insufficient_scope", scope="'.$scopeWajib.'"',
            );
        }

        $pengguna = null;

        if (in_array($klien, ['kasir-web', 'jackrabbit-web'], true)) {
            $sub = $klaim->sub ?? null;
            $username = $klaim->preferred_username ?? null;

            if (! is_string($sub) || $sub === '' || ! is_string($username) || $username === '') {
                return $this->tokenTidakValid($request);
            }

            $nama = $klaim->name ?? null;
            $peran = $klaim->realm_access->roles ?? [];

            $pengguna = [
                'sub' => $sub,
                'username' => $username,
                'nama' => is_string($nama) ? $nama : null,
                'peran' => is_array($peran)
                    ? array_values(array_intersect(self::PERAN_PEGAWAI, array_filter($peran, 'is_string')))
                    : [],
            ];
        }

        if ($peranWajib !== null && ! in_array($peranWajib, $pengguna['peran'] ?? [], true)) {
            return $this->tolak(
                $request,
                403,
                'Akses ditolak',
                'Operasi ini memerlukan akun petugas operasional.',
                'Bearer error="insufficient_scope", scope="'.$scopeWajib.'"',
            );
        }

        $request->attributes->set('klien', $klien);
        $request->attributes->set('pengguna', $pengguna);
        $request->attributes->set('scope', array_values(array_filter($daftarScope, fn (string $scope): bool => $scope !== '')));

        return $next($request);
    }

    private function jwks(): array
    {
        $url = (string) config('oidc.jwks_url');

        return Cache::remember('oidc.jwks:'.hash('sha256', $url), 600, function () use ($url): array {
            $data = Http::timeout(5)->get($url)->throw()->json();

            if (! is_array($data) || ! is_array($data['keys'] ?? null)) {
                throw new UnexpectedValueException('Format JWKS tidak valid.');
            }

            $kunci = array_values(array_filter(
                $data['keys'],
                fn ($key): bool => is_array($key)
                    && ($key['kty'] ?? null) === 'RSA'
                    && ($key['use'] ?? 'sig') === 'sig'
                    && ($key['alg'] ?? 'RS256') === 'RS256',
            ));

            if ($kunci === []) {
                throw new UnexpectedValueException('Kunci penandatangan RS256 tidak ditemukan.');
            }

            return ['keys' => $kunci];
        });
    }

    private function tokenTidakValid(Request $request): Response
    {
        return $this->tolak(
            $request,
            401,
            'Token tidak valid',
            'Access token tidak dapat diverifikasi atau sudah kedaluwarsa.',
            'Bearer realm="jackrabbit"',
        );
    }

    private function tolak(
        Request $request,
        int $status,
        string $judul,
        string $detail,
        string $tantangan,
    ): Response {
        return response()->json([
            'type' => 'about:blank',
            'title' => $judul,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getPathInfo(),
        ], $status, [
            'Content-Type' => 'application/problem+json',
            'WWW-Authenticate' => $tantangan,
        ]);
    }
}
