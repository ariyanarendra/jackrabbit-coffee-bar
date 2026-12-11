<?php

namespace Tests\Feature\Api\V1\Operasional;

use App\Models\PesananOperasional;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerbaruiStatusOperasionalTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['oidc.client_secret' => 'khusus-tes-otomatis']);

        Http::fake([
            config('oidc.introspection_url') => Http::response([
                'active' => true,
                'iss' => config('oidc.issuer'),
                'aud' => config('oidc.audience'),
                'typ' => 'Bearer',
                'exp' => time() + 60,
                'azp' => 'jackrabbit-web',
                'preferred_username' => 'petugas-demo',
                'scope' => 'operasional:tulis',
            ]),
        ]);

        $this->withToken('token-uji');
    }

    public function test_status_dapat_diperbarui_ke_tahap_berikutnya(): void
    {
        $pesanan = $this->buatPesanan();

        $response = $this->patchJson(
            '/api/v1/pesanan/PSN-000001/status',
            [
                'status_operasional' => 'sedang_diproses',
                'pelaku' => 'nama-palsu',
            ],
        );

        $response
            ->assertOk()
            ->assertHeaderContains('Content-Type', 'application/json')
            ->assertJsonPath('data.kode_pesanan', 'PSN-000001')
            ->assertJsonCount(1, 'data.riwayat_status')
            ->assertJsonPath('data.riwayat_status.0.status_sebelum', 'menunggu_diproses')
            ->assertJsonPath('data.riwayat_status.0.status_sesudah', 'sedang_diproses')
            ->assertJsonPath('data.riwayat_status.0.pelaku', 'petugas-demo')
            ->assertJsonPath(
                'data.status_operasional',
                'sedang_diproses',
            );

        $this->assertDatabaseHas('pesanan_operasionals', [
            'kode_pesanan' => 'PSN-000001',
            'status_operasional' => 'sedang_diproses',
        ]);

        $this->assertDatabaseHas('riwayat_status_operasional', [
            'pesanan_operasional_id' => $pesanan->id,
            'status_sebelum' => 'menunggu_diproses',
            'status_sesudah' => 'sedang_diproses',
            'pelaku' => 'petugas-demo',
        ]);

        $this->patchJson('/api/v1/pesanan/PSN-000001/status', [
            'status_operasional' => 'sedang_diproses',
        ])->assertOk();

        $this->assertDatabaseCount('riwayat_status_operasional', 1);
    }

    public function test_status_tidak_dapat_melompati_tahap(): void
    {
        $this->buatPesanan();

        $response = $this->patchJson(
            '/api/v1/pesanan/PSN-000001/status',
            [
                'status_operasional' => 'siap_diambil',
            ],
        );

        $response
            ->assertConflict()
            ->assertHeaderContains(
                'Content-Type',
                'application/problem+json',
            )
            ->assertJsonStructure([
                'type',
                'title',
                'status',
                'detail',
                'instance',
            ])
            ->assertJsonPath('status', 409)
            ->assertJsonPath(
                'instance',
                '/api/v1/pesanan/PSN-000001/status',
            );

        $this->assertDatabaseHas('pesanan_operasionals', [
            'kode_pesanan' => 'PSN-000001',
            'status_operasional' => 'menunggu_diproses',
        ]);

        $this->assertDatabaseCount('riwayat_status_operasional', 0);
    }

    public function test_payload_kosong_returns_problem_details_422(): void
    {
        $this->buatPesanan();

        $response = $this->patchJson(
            '/api/v1/pesanan/PSN-000001/status',
            [],
        );

        $response
            ->assertUnprocessable()
            ->assertHeaderContains(
                'Content-Type',
                'application/problem+json',
            )
            ->assertJsonStructure([
                'type',
                'title',
                'status',
                'detail',
                'instance',
            ])
            ->assertJsonPath('status', 422)
            ->assertJsonPath(
                'instance',
                '/api/v1/pesanan/PSN-000001/status',
            );
    }

    public function test_pesanan_yang_tidak_ada_returns_problem_details_404(): void
    {
        $response = $this->patchJson(
            '/api/v1/pesanan/PSN-999999/status',
            [
                'status_operasional' => 'sedang_diproses',
            ],
        );

        $response
            ->assertNotFound()
            ->assertHeaderContains(
                'Content-Type',
                'application/problem+json',
            )
            ->assertJsonStructure([
                'type',
                'title',
                'status',
                'detail',
                'instance',
            ])
            ->assertJsonPath('status', 404)
            ->assertJsonPath(
                'instance',
                '/api/v1/pesanan/PSN-999999/status',
            );
    }

    private function buatPesanan(): PesananOperasional
    {
        return PesananOperasional::query()->create([
            'event_id' => '9bdb7771-c4c5-4eca-ab7d-4420be544229',
            'kode_pesanan' => 'PSN-000001',
            'kanal' => 'grabfood',
            'nama_pelanggan' => 'Andi',
            'status_pesanan' => 'dikonfirmasi',
            'status_operasional' => 'menunggu_diproses',
            'total' => 50000,
            'payload' => [
                'event_id' => '9bdb7771-c4c5-4eca-ab7d-4420be544229',
                'event_name' => 'PesananDikonfirmasi',
                'occurred_at' => '2026-10-31T03:18:12+00:00',
                'data' => [
                    'kode_pesanan' => 'PSN-000001',
                    'kanal' => 'grabfood',
                    'nama_pelanggan' => 'Andi',
                    'status' => 'dikonfirmasi',
                    'total' => 50000,
                    'items' => [
                        [
                            'kode_menu' => 'MNU-001',
                            'nama_menu' => 'Cafe Latte',
                            'jumlah' => 2,
                            'harga_satuan' => 25000,
                            'subtotal' => 50000,
                        ],
                    ],
                ],
            ],
            'occurred_at' => '2026-10-31 03:18:12',
            'received_at' => '2026-10-31 03:18:13',
        ]);
    }
}
