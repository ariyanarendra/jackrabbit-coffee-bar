<?php

namespace Tests\Feature\Api\V1\Pesanan;

use App\Http\Middleware\VerifikasiAkses;
use App\Messaging\PesananDikonfirmasiPublisher;
use App\Models\Outbox;
use App\Models\Pesanan;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

class KonfirmasiPesananTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifikasiAkses::class);
    }

    public function test_pesanan_menunggu_dapat_dikonfirmasi(): void
    {
        $pesanan = Pesanan::query()->create([
            'kode_pesanan' => 'PSN-000001',
            'kanal' => 'grabfood',
            'nama_pelanggan' => 'Andi',
            'status' => 'menunggu',
            'total' => 50000,
        ]);

        $pesanan->items()->create([
            'kode_menu' => 'MNU-001',
            'nama_menu' => 'Cafe Latte',
            'jumlah' => 2,
            'harga_satuan' => 25000,
            'subtotal' => 50000,
        ]);

        $inventoriUrl = rtrim(
            (string) config('services.inventori.base_url'),
            '/',
        ).'/api/v1/stok/kurangi';

        $tokenUrl = 'http://keycloak-uji.invalid/realms/jackrabbit/protocol/openid-connect/token';

        config(['services.inventori.oauth' => [
            'token_url' => $tokenUrl,
            'client_id' => 'layanan-pemesanan',
            'client_secret' => 'secret-khusus-tes',
        ]]);

        Http::preventStrayRequests();

        Http::fake([
            $tokenUrl => Http::response([
                'access_token' => 'token-inventori-uji',
                'token_type' => 'Bearer',
                'expires_in' => 300,
            ]),
            $inventoriUrl => Http::response([
                'data' => [
                    'kode_pesanan' => 'PSN-000001',
                    'status' => 'stok_dikurangi',
                ],
            ]),
        ]);

        $this->mock(
            PesananDikonfirmasiPublisher::class,
            function (MockInterface $mock): void {
                $mock->shouldNotReceive('publish');
            },
        );

        $response = $this->postJson(
            '/api/v1/pesanan/PSN-000001/konfirmasi',
        );

        $response
            ->assertOk()
            ->assertHeaderContains('Content-Type', 'application/json')
            ->assertExactJson([
                'data' => [
                    'kode_pesanan' => 'PSN-000001',
                    'status' => 'dikonfirmasi',
                ],
            ]);

        Http::assertSent(
            fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === $tokenUrl
                && $request['grant_type'] === 'client_credentials'
                && $request->hasHeader(
                    'Authorization',
                    'Basic '.base64_encode('layanan-pemesanan:secret-khusus-tes'),
                ),
        );

        Http::assertSent(
            fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === $inventoriUrl
                && $request->hasHeader('Authorization', 'Bearer token-inventori-uji')
                && $request->data() === [
                    'kode_pesanan' => 'PSN-000001',
                    'items' => [
                        [
                            'kode_menu' => 'MNU-001',
                            'jumlah' => 2,
                        ],
                    ],
                ],
        );

        $this->assertDatabaseHas('pesanans', [
            'kode_pesanan' => 'PSN-000001',
            'status' => 'dikonfirmasi',
        ]);

        $this->assertDatabaseCount('outbox', 1);
        $pesan = Outbox::query()->sole();

        $this->assertSame('pesanan.dikonfirmasi', $pesan->routing_key);
        $this->assertSame('PesananDikonfirmasi', $pesan->jenis);
        $this->assertNull($pesan->dikirim_pada);
        $this->assertSame($pesan->message_id, $pesan->payload['event_id']);
        $this->assertSame('PesananDikonfirmasi', $pesan->payload['event_name']);
        $data = $pesan->payload['data'];
        $this->assertSame('PSN-000001', $data['kode_pesanan']);
        $this->assertSame('grabfood', $data['kanal']);
        $this->assertSame('Andi', $data['nama_pelanggan']);
        $this->assertSame('dikonfirmasi', $data['status']);
        $this->assertSame(50000, $data['total']);
        $this->assertCount(1, $data['items']);
        $item = $data['items'][0];
        $this->assertSame('MNU-001', $item['kode_menu']);
        $this->assertSame('Cafe Latte', $item['nama_menu']);
        $this->assertSame(2, $item['jumlah']);
        $this->assertSame(25000, $item['harga_satuan']);
        $this->assertSame(50000, $item['subtotal']);
    }

    public function test_pesanan_dibatalkan_tidak_dapat_dikonfirmasi(): void
    {
        Pesanan::query()->create([
            'kode_pesanan' => 'PSN-000001',
            'kanal' => 'grabfood',
            'nama_pelanggan' => 'Andi',
            'status' => 'dibatalkan',
            'total' => 50000,
        ]);

        $response = $this->postJson(
            '/api/v1/pesanan/PSN-000001/konfirmasi',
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
                '/api/v1/pesanan/PSN-000001/konfirmasi',
            );

        $this->assertDatabaseHas('pesanans', [
            'kode_pesanan' => 'PSN-000001',
            'status' => 'dibatalkan',
        ]);
    }

    public function test_pesanan_yang_tidak_ada_returns_problem_details_404(): void
    {
        $response = $this->postJson(
            '/api/v1/pesanan/PSN-999999/konfirmasi',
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
                '/api/v1/pesanan/PSN-999999/konfirmasi',
            );
    }
}
