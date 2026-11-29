<?php

namespace Tests\Feature\Api\V1\Pesanan;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AksesCheckpointTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_endpoint_tanpa_token_ditolak_sebelum_menghubungi_keycloak(): void
    {
        Http::fake();

        $this->getJson('/api/v1/pesanan/PSN-999999')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="jackrabbit"');

        Http::assertNothingSent();
    }

    public function test_token_nonaktif_ditolak(): void
    {
        $this->palsukanIntrospeksi(['active' => false]);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan/PSN-999999')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
    }

    public function test_token_untuk_layanan_lain_ditolak(): void
    {
        $this->palsukanIntrospeksi(['aud' => 'layanan-lain']);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan/PSN-999999')->assertUnauthorized();
    }

    public function test_token_valid_tanpa_scope_yang_dibutuhkan_ditolak(): void
    {
        $this->palsukanIntrospeksi(['scope' => 'pesanan:baca']);

        $this->withToken('token-uji')->postJson('/api/v1/pesanan', [])
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="pesanan:tulis"');
    }

    public function test_token_dan_scope_yang_valid_dapat_mencapai_controller(): void
    {
        $this->palsukanIntrospeksi([]);

        $this->withToken('token-uji')->getJson('/api/v1/pesanan/PSN-999999')->assertNotFound();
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
                'scope' => 'pesanan:baca',
            ], $klaim)),
        ]);
    }
}
