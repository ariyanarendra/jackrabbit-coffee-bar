<?php

namespace Tests\Feature\Api\V1\Inventori;

use App\Models\Menu;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AutentikasiInventoriTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const MENU = 'MNU-P07-001';

    private const PESANAN = 'PSN-P07-001';

    private const KEY_ID = 'jackrabbit-uji';

    private static ?OpenSSLAsymmetricKey $kunciUji = null;

    private function palsukanJwks(): OpenSSLAsymmetricKey
    {
        $kunciUji = self::$kunciUji ??= $this->buatKunciRsa();

        $detail = openssl_pkey_get_details($kunciUji);
        $this->assertIsArray($detail);
        $rsa = $detail['rsa'];

        Http::preventStrayRequests();
        Http::fake([
            config('oidc.jwks_url') => Http::response([
                'keys' => [[
                    'kid' => self::KEY_ID,
                    'kty' => 'RSA',
                    'alg' => 'RS256',
                    'use' => 'sig',
                    'n' => JWT::urlsafeB64Encode($rsa['n']),
                    'e' => JWT::urlsafeB64Encode($rsa['e']),
                ]],
            ]),
        ]);

        return $kunciUji;
    }

    public function test_tanpa_token_menu_mengembalikan_401_problem_details_dan_tantangan_bearer(): void
    {
        $this->buatMenu();

        $this->getJson('/api/v1/menu/'.self::MENU)
            ->assertUnauthorized()
            ->assertHeaderContains('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer realm="jackrabbit"')
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance'])
            ->assertJsonPath('status', 401);
    }

    public function test_tanpa_token_menu_yang_tidak_ada_juga_mengembalikan_401(): void
    {
        $this->getJson('/api/v1/menu/MNU-P07-TIDAK-ADA')
            ->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $klaim
     */
    #[DataProvider('tokenTidakValid')]
    public function test_token_tidak_valid_mengembalikan_401(array $klaim, bool $kunciBerbeda = false): void
    {
        $this->buatMenu();
        $kunci = $kunciBerbeda ? $this->buatKunciRsa() : null;

        $this->withToken($this->token($klaim, $kunci))
            ->getJson('/api/v1/menu/'.self::MENU)
            ->assertUnauthorized()
            ->assertHeaderContains('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 401);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1?: bool}>
     */
    public static function tokenTidakValid(): array
    {
        return [
            'tanda tangan berbeda' => [[], true],
            'kedaluwarsa' => [['iat' => time() - 900, 'exp' => time() - 600]],
            'penerbit lain' => [['iss' => 'https://issuer-uji.invalid/realms/jackrabbit']],
            'untuk layanan lain' => [['aud' => 'layanan-pemesanan']],
        ];
    }

    public function test_token_laporan_boleh_membaca_menu_dan_menerima_200(): void
    {
        $this->buatMenu();

        $this->withToken($this->tokenLaporan())
            ->getJson('/api/v1/menu/'.self::MENU)
            ->assertOk()
            ->assertJsonPath('data.stok', 10);
    }

    public function test_token_laporan_boleh_cek_stok_dengan_post_dan_menerima_200(): void
    {
        $this->buatMenu();

        $this->withToken($this->tokenLaporan())
            ->postJson('/api/v1/stok/cek', ['items' => $this->items()])
            ->assertOk()
            ->assertJsonPath('data.tersedia', true);

        $this->assertDatabaseHas('menus', ['kode_menu' => self::MENU, 'stok' => 10]);
    }

    public function test_token_laporan_menerima_403_saat_mencoba_mengurangi_stok(): void
    {
        $this->buatMenu();

        $response = $this->withToken($this->tokenLaporan())
            ->postJson('/api/v1/stok/kurangi', [
                'kode_pesanan' => self::PESANAN,
                'items' => $this->items(),
            ]);

        $response
            ->assertForbidden()
            ->assertHeaderContains('Content-Type', 'application/problem+json')
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="inventori:tulis"')
            ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance'])
            ->assertJsonPath('status', 403);

        $this->assertDatabaseHas('menus', ['kode_menu' => self::MENU, 'stok' => 10]);
        $this->assertDatabaseMissing('pengurangan_stoks', ['kode_pesanan' => self::PESANAN]);
    }

    public function test_token_layanan_pemesanan_boleh_mengurangi_stok_dan_menerima_200(): void
    {
        $this->buatMenu();

        $this->withToken($this->token([
            'azp' => 'layanan-pemesanan',
            'scope' => 'inventori:baca inventori:tulis',
        ]))->postJson('/api/v1/stok/kurangi', [
            'kode_pesanan' => self::PESANAN,
            'items' => $this->items(),
        ])->assertOk()
            ->assertJsonPath('data.status', 'stok_dikurangi');

        $this->assertDatabaseHas('menus', ['kode_menu' => self::MENU, 'stok' => 8]);
        $this->assertDatabaseHas('pengurangan_stoks', ['kode_pesanan' => self::PESANAN]);
    }

    public function test_batas_permintaan_dihitung_terpisah_untuk_setiap_klien(): void
    {
        config(['oidc.batas_per_menit' => 3]);

        $this->buatMenu();

        $url = '/api/v1/menu/'.self::MENU;
        $tokenLaporan = $this->tokenLaporan();

        for ($percobaan = 1; $percobaan <= 3; $percobaan++) {
            $this->withToken($tokenLaporan)->getJson($url)->assertOk();
        }

        $this->withToken($tokenLaporan)->getJson($url)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeaderContains('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 429);

        $tokenPemesanan = $this->token([
            'azp' => 'layanan-pemesanan',
            'scope' => 'inventori:baca inventori:tulis',
        ]);

        $this->withToken($tokenPemesanan)->getJson($url)->assertOk();
    }

    private function buatMenu(): void
    {
        Menu::query()->create([
            'kode_menu' => self::MENU,
            'nama_menu' => 'Cafe Latte',
            'harga_satuan' => 25000,
            'stok' => 10,
        ]);
    }

    /**
     * @return list<array{kode_menu: string, jumlah: int}>
     */
    private function items(): array
    {
        return [['kode_menu' => self::MENU, 'jumlah' => 2]];
    }

    private function tokenLaporan(): string
    {
        return $this->token(['aud' => ['layanan-inventori', 'layanan-pemesanan']]);
    }

    /**
     * @param  array<string, mixed>  $klaim
     */
    private function token(array $klaim = [], ?OpenSSLAsymmetricKey $kunci = null): string
    {
        $kunciUji = $this->palsukanJwks();
        $sekarang = time();

        return JWT::encode(array_replace([
            'iss' => config('oidc.issuer'),
            'aud' => 'layanan-inventori',
            'azp' => 'laporan',
            'scope' => 'inventori:baca pesanan:baca',
            'iat' => $sekarang,
            'exp' => $sekarang + 300,
        ], $klaim), $kunci ?? $kunciUji, 'RS256', self::KEY_ID);
    }

    private function buatKunciRsa(): OpenSSLAsymmetricKey
    {
        $kunci = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);

        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $kunci);

        return $kunci;
    }
}
