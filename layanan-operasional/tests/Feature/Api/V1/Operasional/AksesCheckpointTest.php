<?php

namespace Tests\Feature\Api\V1\Operasional;

use App\Models\PesananOperasional;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AksesCheckpointTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_endpoint_tanpa_token_ditolak_sebelum_menghubungi_keycloak(): void
    {
        Http::fake();

        $this->getJson('/api/v1/pesanan')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="jackrabbit"');

        $this->getJson('/api/v1/pantau-pesanan')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_token_nonaktif_ditolak(): void
    {
        $this->palsukanIntrospeksi(['active' => false]);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
    }

    public function test_token_untuk_layanan_lain_ditolak(): void
    {
        $this->palsukanIntrospeksi(['aud' => 'layanan-lain']);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan')->assertUnauthorized();
    }

    public function test_token_valid_tanpa_scope_yang_dibutuhkan_ditolak(): void
    {
        $this->palsukanIntrospeksi(['scope' => 'operasional:baca']);

        $this->withToken('token-uji')->patchJson('/api/v1/pesanan/PSN-999999/status', [])
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="operasional:tulis"');
    }

    public function test_token_dan_scope_yang_valid_dapat_mencapai_controller(): void
    {
        $this->palsukanIntrospeksi([]);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan')->assertOk();
    }

    public function test_kasir_melihat_status_pos_hari_ini_tanpa_akses_perubahan_status_umum(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(10, 0));
        $this->palsukanIntrospeksi(['scope' => 'pesanan:tulis']);

        $rows = [
            ['PSN-000001', 'pos', 'sedang_diproses', '2026-12-13 16:59:59'],
            ['PSN-000002', 'pos', 'siap_diambil', '2026-12-13 17:00:00'],
            ['PSN-000003', 'pos', 'selesai', '2026-12-14 07:01:00'],
            ['PSN-000004', 'grabfood', 'siap_diambil', '2026-12-14 07:00:00'],
            ['PSN-000005', 'pos', 'menunggu_diproses', '2026-12-14 17:00:00'],
        ];

        foreach ($rows as [$kode, $kanal, $status, $waktu]) {
            PesananOperasional::query()->create([
                'event_id' => '9bdb7771-c4c5-4eca-ab7d-'.substr($kode, 4).'000000',
                'kode_pesanan' => $kode,
                'kanal' => $kanal,
                'nama_pelanggan' => 'Demo '.$kode,
                'status_pesanan' => 'dikonfirmasi',
                'status_operasional' => $status,
                'total' => 22000,
                'payload' => [],
                'occurred_at' => $waktu,
                'received_at' => $waktu,
            ]);
        }

        $this->withToken('token-uji')->getJson('/api/v1/pantau-pesanan')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertExactJson([
                'data' => [
                    [
                        'kode_pesanan' => 'PSN-000003',
                        'nama_pelanggan' => 'Demo PSN-000003',
                        'status_operasional' => 'selesai',
                    ],
                    [
                        'kode_pesanan' => 'PSN-000002',
                        'nama_pelanggan' => 'Demo PSN-000002',
                        'status_operasional' => 'siap_diambil',
                    ],
                ],
            ]);

        $this->getJson('/api/v1/pesanan/PSN-000002')->assertForbidden();
        $this->patchJson('/api/v1/pesanan/PSN-000002/status', ['status_operasional' => 'selesai'])
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="operasional:tulis"');
    }

    public function test_pegawai_tanpa_izin_kasir_tidak_dapat_membuka_panel_pantau(): void
    {
        $this->palsukanIntrospeksi(['scope' => 'openid']);

        $this->withToken('token-uji')->getJson('/api/v1/pantau-pesanan')
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="pesanan:tulis"');
    }

    public function test_kasir_menyelesaikan_pesanan_pos_dan_bisa_membaca_struk_yang_sama(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(6, 45, 12));
        $this->palsukanIntrospeksi(['scope' => 'pesanan:tulis', 'preferred_username' => 'ari']);
        $pesanan = $this->buatPesananUntukStruk('PSN-001', 'pos', 'siap_diambil');
        $url = '/api/v1/pantau-pesanan/PSN-001';

        $this->withToken('token-uji')->getJson($url.'/struk')->assertConflict();
        $pertama = $this->patchJson($url.'/selesai')->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('data.kode_pesanan', 'PSN-001')
            ->assertJsonPath('data.status_operasional', 'selesai')
            ->assertJsonPath('data.diselesaikan_oleh', 'ari')
            ->assertJsonPath('data.waktu_transaksi', '2026-12-14T06:40:00+00:00')
            ->assertJsonPath('data.waktu_selesai', '2026-12-14T06:45:12+00:00')
            ->assertJsonPath('data.nama_pelanggan', 'Demo')
            ->assertJsonPath('data.items.0.nama_menu', 'Americano')
            ->assertJsonPath('data.items.0.jumlah', 2)
            ->assertJsonPath('data.items.0.harga_satuan', 22000)
            ->assertJsonPath('data.items.0.subtotal', 44000)
            ->assertJsonPath('data.total', 44000)
            ->json();

        $this->travel(1)->minutes();
        $this->patchJson($url.'/selesai')->assertOk()->assertExactJson($pertama);
        $this->getJson($url.'/struk')->assertOk()->assertExactJson($pertama);
        $this->assertSame('selesai', $pesanan->refresh()->status_operasional);
        $this->assertDatabaseCount('riwayat_status_operasional', 1);
        $this->assertDatabaseHas('riwayat_status_operasional', [
            'pesanan_operasional_id' => $pesanan->id,
            'status_sebelum' => 'siap_diambil',
            'status_sesudah' => 'selesai',
            'pelaku' => 'ari',
        ]);
    }

    public function test_kasir_tidak_bisa_melompati_status_atau_menyelesaikan_pesanan_non_pos(): void
    {
        $this->palsukanIntrospeksi(['scope' => 'pesanan:tulis', 'preferred_username' => 'ari']);
        $this->buatPesananUntukStruk('PSN-001', 'pos', 'sedang_diproses');
        $this->buatPesananUntukStruk('PSN-002', 'grabfood', 'siap_diambil');

        $this->withToken('token-uji')->patchJson('/api/v1/pantau-pesanan/PSN-001/selesai')->assertConflict();
        $this->patchJson('/api/v1/pantau-pesanan/PSN-002/selesai')->assertNotFound();
        $this->getJson('/api/v1/pantau-pesanan/PSN-002/struk')->assertNotFound();
        $this->assertDatabaseEmpty('riwayat_status_operasional');
    }

    public function test_pemilik_tidak_bisa_membuka_struk_kasir_atau_menyelesaikan_pesanan(): void
    {
        $this->palsukanIntrospeksi(['scope' => 'operasional:baca', 'preferred_username' => 'tia']);

        $this->withToken('token-uji')->patchJson('/api/v1/pantau-pesanan/PSN-001/selesai')->assertForbidden();
        $this->getJson('/api/v1/pantau-pesanan/PSN-001/struk')->assertForbidden();
    }

    private function buatPesananUntukStruk(string $kode, string $kanal, string $status): PesananOperasional
    {
        return PesananOperasional::query()->create([
            'event_id' => (string) Str::uuid(),
            'kode_pesanan' => $kode,
            'kanal' => $kanal,
            'nama_pelanggan' => 'Demo',
            'status_pesanan' => 'dikonfirmasi',
            'status_operasional' => $status,
            'total' => 44000,
            'payload' => ['data' => ['items' => [[
                'kode_menu' => 'MNU-001',
                'nama_menu' => 'Americano',
                'jumlah' => 2,
                'harga_satuan' => 22000,
                'subtotal' => 44000,
            ]]]],
            'occurred_at' => '2026-12-14 06:40:00',
            'received_at' => '2026-12-14 06:40:01',
        ]);
    }

    private function palsukanIntrospeksi(array $klaim): void
    {
        config(['oidc.client_secret' => 'khusus-tes-otomatis']);

        Http::fake([
            config('oidc.introspection_url') => Http::response(array_replace([
                'active' => true,
                'iss' => config('oidc.issuer'),
                'aud' => config('oidc.audience'),
                'exp' => time() + 60,
                'typ' => 'Bearer',
                'azp' => 'jackrabbit-web',
                'scope' => 'operasional:baca',
            ], $klaim)),
        ]);
    }
}
