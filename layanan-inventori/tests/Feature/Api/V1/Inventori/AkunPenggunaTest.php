<?php

namespace Tests\Feature\Api\V1\Inventori;

use App\Models\Menu;
use App\Models\RiwayatStok;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Tests\TestCase;

class AkunPenggunaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const ARI_SUB = '10000000-0000-4000-8000-000000000001';

    private const KEY_ID = 'jackrabbit-3b-uji';

    private const KODE_MENU = 'MNU-3B-001';

    private const KODE_PESANAN = 'PSN-3B-001';

    private const RIWAYAT_URL = '/api/v1/menu/'.self::KODE_MENU.'/riwayat-stok';

    private static ?OpenSSLAsymmetricKey $kunciUji = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$kunciUji ??= $this->buatKunci();
        $detailKunci = openssl_pkey_get_details(self::$kunciUji);
        $this->assertIsArray($detailKunci);

        Http::preventStrayRequests();
        Http::fake([
            config('oidc.jwks_url') => Http::response([
                'keys' => [[
                    'kid' => self::KEY_ID,
                    'kty' => 'RSA',
                    'alg' => 'RS256',
                    'use' => 'sig',
                    'n' => JWT::urlsafeB64Encode($detailKunci['rsa']['n']),
                    'e' => JWT::urlsafeB64Encode($detailKunci['rsa']['e']),
                ]],
            ]),
        ]);
    }

    public function test_pemesanan_mengembalikan_stok_sekali_dan_pengurangan_susulan_ditolak(): void
    {
        $this->buatMenu();
        $payload = [
            'kode_pesanan' => self::KODE_PESANAN,
            'items' => [['kode_menu' => self::KODE_MENU, 'jumlah' => 2]],
        ];
        $url = '/api/v1/stok/batalkan-pengurangan';
        $this->withToken($this->tokenAri())->postJson($url, $payload)->assertForbidden();

        $this->withToken($this->tokenPemesanan());
        $this->postJson('/api/v1/stok/kurangi', $payload)->assertOk();
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.status', 'pengurangan_dibatalkan');
        $this->postJson($url, $payload)->assertOk();
        $this->postJson('/api/v1/stok/kurangi', $payload)->assertConflict();
        $this->assertDatabaseCount('riwayat_stok', 2);
        $this->assertDatabaseHas('riwayat_stok', [
            'kode_pesanan' => self::KODE_PESANAN,
            'perubahan' => 2,
            'alasan' => 'pembatalan',
            'oleh' => 'klien:layanan-pemesanan',
        ]);
        $this->assertDatabaseHas('menus', ['kode_menu' => self::KODE_MENU, 'stok' => 10]);
    }

    public function test_pembatalan_sebelum_pengurangan_menolak_pengurangan_yang_terlambat(): void
    {
        $this->buatMenu();
        $payload = [
            'kode_pesanan' => self::KODE_PESANAN,
            'items' => [['kode_menu' => self::KODE_MENU, 'jumlah' => 2]],
        ];

        $this->withToken($this->tokenPemesanan());
        $this->postJson('/api/v1/stok/batalkan-pengurangan', $payload)->assertOk();
        $this->postJson('/api/v1/stok/kurangi', $payload)->assertConflict();
        $this->assertDatabaseEmpty('riwayat_stok');
        $this->assertDatabaseHas('menus', ['kode_menu' => self::KODE_MENU, 'stok' => 10]);
    }

    public function test_profil_memerlukan_token(): void
    {
        $this->getJson('/api/v1/saya')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="jackrabbit"')
            ->assertJsonPath('status', 401);
    }

    public function test_profil_ari_menampilkan_identitas_dan_peran_inventori(): void
    {
        $this->withToken($this->tokenAri())
            ->getJson('/api/v1/saya')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'jenis' => 'pengguna',
                    'username' => 'ari',
                    'nama' => 'Ari Jackrabbit',
                    'peran' => ['kasir'],
                    'scope' => ['openid', 'inventori:baca', 'inventori:tulis'],
                    'klien' => 'kasir-web',
                ],
            ]);
    }

    public function test_mina_bisa_melihat_profil_tetapi_tidak_bisa_membaca_inventori(): void
    {
        $this->buatMenu();

        $this->withToken($this->tokenPegawai('mina', [], 'openid'));

        $this->getJson('/api/v1/saya')
            ->assertOk()
            ->assertJsonPath('data.username', 'mina')
            ->assertJsonPath('data.peran', []);

        $this->getJson('/api/v1/menu/'.self::KODE_MENU)->assertForbidden();
        $this->getJson(self::RIWAYAT_URL)->assertForbidden();
    }

    public function test_profil_service_account_membedakan_aplikasi_dari_pegawai(): void
    {
        $this->withToken($this->tokenPemesanan())
            ->getJson('/api/v1/saya')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'jenis' => 'service-account',
                    'username' => null,
                    'nama' => null,
                    'peran' => [],
                    'scope' => ['inventori:baca', 'inventori:tulis'],
                    'klien' => 'layanan-pemesanan',
                ],
            ]);
    }

    public function test_tia_bisa_membaca_riwayat_ari_dan_request_ulang_tidak_menambah_riwayat(): void
    {
        $menu = $this->buatMenu();

        $this->withToken($this->tokenAri());
        $this->postJson('/api/v1/stok/kurangi', $this->payload())->assertOk();
        $this->postJson('/api/v1/stok/kurangi', $this->payload())->assertOk();

        $this->assertSame(8, $menu->refresh()->stok);
        $this->assertDatabaseCount('riwayat_stok', 1);
        $this->assertDatabaseHas('riwayat_stok', [
            'menu_id' => $menu->id,
            'kode_pesanan' => self::KODE_PESANAN,
            'oleh' => 'ari',
            'sub' => self::ARI_SUB,
        ]);

        $this->withToken($this->tokenTia())
            ->getJson(self::RIWAYAT_URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_pesanan', self::KODE_PESANAN)
            ->assertJsonPath('data.0.perubahan', -2)
            ->assertJsonPath('data.0.alasan', 'penjualan')
            ->assertJsonPath('data.0.stok_sesudah', 8)
            ->assertJsonPath('data.0.oleh', 'ari')
            ->assertJsonPath('data.0.klien', 'kasir-web')
            ->assertJsonStructure(['data' => [['waktu']]]);
    }

    public function test_tia_tidak_bisa_mengurangi_stok(): void
    {
        $menu = $this->buatMenu();

        $this->withToken($this->tokenTia())
            ->postJson('/api/v1/stok/kurangi', $this->payload())
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="inventori:tulis"');

        $this->assertSame(10, $menu->refresh()->stok);
    }

    public function test_pengurangan_otomatis_dicatat_atas_nama_klien_pemesanan(): void
    {
        $menu = $this->buatMenu();

        $this->withToken($this->tokenPemesanan())
            ->postJson('/api/v1/stok/kurangi', $this->payload())
            ->assertOk();

        $this->assertDatabaseHas('riwayat_stok', [
            'menu_id' => $menu->id,
            'kode_pesanan' => self::KODE_PESANAN,
            'oleh' => 'klien:layanan-pemesanan',
            'klien' => 'layanan-pemesanan',
            'sub' => null,
        ]);
    }

    public function test_riwayat_kosong_untuk_menu_ada_dan_404_untuk_menu_yang_tidak_ada(): void
    {
        $this->buatMenu();
        $this->withToken($this->tokenTia());

        $this->getJson(self::RIWAYAT_URL)->assertOk()->assertExactJson(['data' => []]);

        $this->getJson('/api/v1/menu/MNU-3B-999/riwayat-stok')
            ->assertNotFound()
            ->assertHeaderContains('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 404);
    }

    public function test_gagal_mencatat_riwayat_membatalkan_pengurangan_stok(): void
    {
        $menu = $this->buatMenu();

        Event::listen('eloquent.creating: '.RiwayatStok::class, function (): void {
            throw new RuntimeException('Simulasi gagal menyimpan riwayat stok.');
        });

        $this->withToken($this->tokenAri())
            ->postJson('/api/v1/stok/kurangi', $this->payload())
            ->assertInternalServerError()
            ->assertHeaderContains('Content-Type', 'application/problem+json');

        $this->assertSame(10, $menu->refresh()->stok);
        $this->assertDatabaseCount('pengurangan_stoks', 0);
        $this->assertDatabaseCount('riwayat_stok', 0);
    }

    public function test_petugas_menambah_stok_satu_kali_dan_pemilik_dapat_membaca_riwayatnya(): void
    {
        $menu = $this->buatMenu();
        $menu->update(['stok' => 0]);
        $token = $this->tokenPegawai('petugas-demo', ['petugas-operasional'], 'openid operasional:baca operasional:tulis');
        $payload = ['kode_menu' => self::KODE_MENU, 'jumlah' => 6, 'restok_id' => (string) Str::uuid()];

        $this->withToken($token)->getJson('/api/v1/stok/operasional')
            ->assertOk()
            ->assertJsonPath('data.0.stok', 0);
        $this->postJson('/api/v1/stok/tambah', $payload)->assertOk()->assertJsonPath('data.stok', 6);
        $this->postJson('/api/v1/stok/tambah', $payload)->assertOk()->assertJsonPath('data.stok', 6);
        $this->postJson('/api/v1/stok/tambah', [...$payload, 'jumlah' => 7])->assertConflict();
        $this->postJson('/api/v1/stok/tambah', [...$payload, 'jumlah' => 0])->assertUnprocessable();
        $this->assertSame(6, $menu->refresh()->stok);
        $this->assertDatabaseCount('riwayat_stok', 1);
        $this->assertDatabaseHas('riwayat_stok', ['restok_id' => $payload['restok_id'], 'oleh' => 'petugas-demo']);

        $this->withToken($this->tokenAri())->getJson('/api/v1/menu/'.self::KODE_MENU)
            ->assertOk()
            ->assertJsonPath('data.stok', 6);
        $this->withToken($this->tokenTia())->getJson(self::RIWAYAT_URL)
            ->assertOk()
            ->assertJsonPath('data.0.kode_pesanan', null)
            ->assertJsonPath('data.0.alasan', 'restok')
            ->assertJsonPath('data.0.perubahan', 6)
            ->assertJsonPath('data.0.stok_sesudah', 6);
    }

    public function test_restok_memerlukan_scope_dan_peran_petugas_operasional(): void
    {
        $menu = $this->buatMenu();
        $payload = ['kode_menu' => self::KODE_MENU, 'jumlah' => 3, 'restok_id' => (string) Str::uuid()];

        $this->postJson('/api/v1/stok/tambah', $payload)->assertUnauthorized();
        $this->withToken($this->tokenAri())->postJson('/api/v1/stok/tambah', $payload)->assertForbidden();
        $this->withToken($this->tokenPegawai('pegawai', ['kasir'], 'openid operasional:tulis'))
            ->getJson('/api/v1/stok/operasional')
            ->assertForbidden();
        $this->postJson('/api/v1/stok/tambah', $payload)->assertForbidden();

        $this->assertSame(10, $menu->refresh()->stok);
        $this->assertDatabaseEmpty('riwayat_stok');
    }

    private function buatMenu(): Menu
    {
        return Menu::query()->create([
            'kode_menu' => self::KODE_MENU,
            'nama_menu' => 'Cafe Latte 3B',
            'harga_satuan' => 25000,
            'stok' => 10,
        ]);
    }

    /**
     * @return array{kode_pesanan: string, items: list<array{kode_menu: string, jumlah: int}>}
     */
    private function payload(): array
    {
        return [
            'kode_pesanan' => self::KODE_PESANAN,
            'items' => [['kode_menu' => self::KODE_MENU, 'jumlah' => 2]],
        ];
    }

    private function tokenAri(): string
    {
        return $this->tokenPegawai('ari', ['kasir'], 'openid inventori:baca inventori:tulis', self::ARI_SUB);
    }

    private function tokenTia(): string
    {
        return $this->tokenPegawai('tia', ['pemilik'], 'openid inventori:baca');
    }

    /**
     * @param  list<string>  $peran
     */
    private function tokenPegawai(string $username, array $peran, string $scope, ?string $sub = null): string
    {
        return $this->token([
            'azp' => 'kasir-web',
            'sub' => $sub ?? (string) Str::uuid(),
            'preferred_username' => $username,
            'name' => ucfirst($username).' Jackrabbit',
            'realm_access' => ['roles' => [...$peran, 'default-roles-jackrabbit']],
            'scope' => $scope,
        ]);
    }

    private function tokenPemesanan(): string
    {
        return $this->token([
            'azp' => 'layanan-pemesanan',
            'sub' => '10000000-0000-4000-8000-000000000002',
            'scope' => 'inventori:baca inventori:tulis',
        ]);
    }

    /**
     * @param  array<string, mixed>  $klaim
     */
    private function token(array $klaim): string
    {
        $sekarang = time();

        return JWT::encode([
            'iss' => config('oidc.issuer'),
            'aud' => config('oidc.audience'),
            'iat' => $sekarang,
            'exp' => $sekarang + 300,
            ...$klaim,
        ], self::$kunciUji, 'RS256', self::KEY_ID);
    }

    private function buatKunci(): OpenSSLAsymmetricKey
    {
        $kunci = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);

        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $kunci);

        return $kunci;
    }
}
