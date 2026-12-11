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
            ->post('/api/v1/stok/kurangi', $this->payloadStok($pesanan));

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

    public function batalkanPengurangan(Pesanan $pesanan): void
    {
        $response = Http::baseUrl(rtrim((string) config('services.inventori.base_url'), '/'))
            ->acceptJson()
            ->asJson()
            ->timeout(5)
            ->withToken($this->ambilAccessToken())
            ->post('/api/v1/stok/batalkan-pengurangan', $this->payloadStok($pesanan))
            ->throw();

        if (
            $response->json('data.kode_pesanan') !== $pesanan->kode_pesanan
            || $response->json('data.status') !== 'pengurangan_dibatalkan'
        ) {
            throw new UnexpectedValueException('Inventori belum mengonfirmasi pembatalan pengurangan stok.');
        }
    }

    /** @return array{kode_pesanan: string, items: list<array{kode_menu: string, jumlah: int}>} */
    private function payloadStok(Pesanan $pesanan): array
    {
        return [
            'kode_pesanan' => $pesanan->kode_pesanan,
            'items' => $pesanan->items
                ->map(fn ($item): array => [
                    'kode_menu' => $item->kode_menu,
                    'jumlah' => $item->jumlah,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<array{kode_menu: string, jumlah: int}>  $items
     * @return list<array{kode_menu: string, nama_menu: string, jumlah: int, harga_satuan: int}>
     */
    public function lengkapiItem(array $items): array
    {
        $baseUrl = rtrim((string) config('services.inventori.base_url'), '/');
        $http = Http::baseUrl($baseUrl)->acceptJson()->timeout(5)->withToken($this->ambilAccessToken());
        $hasil = [];

        foreach ($items as $item) {
            $response = $http->get('/api/v1/menu/'.rawurlencode($item['kode_menu']));

            if ($response->notFound()) {
                throw new StokInventoriTidakTersediaException('Menu tidak ditemukan di Inventori.');
            }

            $menu = $response->throw()->json('data');

            if (
                ($menu['kode_menu'] ?? null) !== $item['kode_menu']
                || ! is_string($menu['nama_menu'] ?? null)
                || ! is_int($menu['harga_satuan'] ?? null)
                || $menu['harga_satuan'] < 0
            ) {
                throw new UnexpectedValueException('Detail menu dari Inventori tidak sesuai kontrak.');
            }

            $hasil[] = [
                'kode_menu' => $menu['kode_menu'],
                'nama_menu' => $menu['nama_menu'],
                'jumlah' => (int) $item['jumlah'],
                'harga_satuan' => $menu['harga_satuan'],
            ];
        }

        return $hasil;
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