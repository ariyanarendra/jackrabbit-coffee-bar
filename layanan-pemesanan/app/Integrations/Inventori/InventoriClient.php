<?php

namespace App\Integrations\Inventori;

use App\Exceptions\StokInventoriTidakTersediaException;
use App\Models\Pesanan;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class InventoriClient
{
    public function kurangiStok(Pesanan $pesanan): void
    {
        $baseUrl = rtrim(
            (string) config('services.inventori.base_url'),
            '/',
        );

        $response = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout(5)
            ->withToken($this->ambilAccessToken())
            ->post('/api/v1/stok/kurangi', [
                'kode_pesanan' => $pesanan->kode_pesanan,
                'items' => $pesanan->items
                    ->map(fn ($item): array => [
                        'kode_menu' => $item->kode_menu,
                        'jumlah' => $item->jumlah,
                    ])
                    ->values()
                    ->all(),
            ]);

        if (in_array($response->status(), [404, 409], true)) {
            $detail = $response->json('detail');

            if (is_string($detail)) {
                throw new StokInventoriTidakTersediaException($detail);
            }

            throw new StokInventoriTidakTersediaException;
        }

        $response->throw();

        if (
            $response->json('data.kode_pesanan') !== $pesanan->kode_pesanan
            || $response->json('data.status') !== 'stok_dikurangi'
        ) {
            throw new UnexpectedValueException(
                'Respons layanan Inventori tidak sesuai kontrak.',
            );
        }
    }

    private function ambilAccessToken(): string
    {
        $tokenUrl = config('services.inventori.oauth.token_url');
        $clientId = config('services.inventori.oauth.client_id');
        $clientSecret = config('services.inventori.oauth.client_secret');

        if (
            ! is_string($tokenUrl) || trim($tokenUrl) === ''
            || ! is_string($clientId) || trim($clientId) === ''
            || ! is_string($clientSecret) || trim($clientSecret) === ''
        ) {
            throw new UnexpectedValueException('Konfigurasi OAuth Inventori belum lengkap.');
        }

        $token = Http::asForm()
            ->acceptJson()
            ->withBasicAuth($clientId, $clientSecret)
            ->timeout(5)
            ->post($tokenUrl, ['grant_type' => 'client_credentials'])
            ->throw()
            ->json('access_token');

        if (! is_string($token) || trim($token) === '') {
            throw new UnexpectedValueException('Keycloak tidak mengembalikan access token Inventori.');
        }

        return $token;
    }
}