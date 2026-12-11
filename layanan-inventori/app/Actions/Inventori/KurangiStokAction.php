<?php

namespace App\Actions\Inventori;

use App\Exceptions\KonflikIdempotensiException;
use App\Exceptions\StokTidakMencukupiException;
use App\Models\Menu;
use App\Models\PenguranganStok;
use App\Models\RiwayatStok;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class KurangiStokAction
{
    /**
     * @param  list<array{kode_menu: string, jumlah: int}>  $items
     * @param  array{sub: string, username: string}|null  $pengguna
     * @return array{kode_pesanan: string, status: string}
     */
    public function handle(
        string $kodePesanan,
        array $items,
        ?string $klien = null,
        ?array $pengguna = null,
    ): array {
        $oleh = $pengguna['username'] ?? ($klien === null ? 'tidak-diketahui' : 'klien:'.$klien);
        $itemsTerurut = $this->urutkanItem($items);
        $payloadHash = $this->hashItem($itemsTerurut);

        return DB::transaction(function () use (
            $kodePesanan,
            $itemsTerurut,
            $payloadHash,
            $klien,
            $pengguna,
            $oleh,
        ): array {
            $penguranganSebelumnya = PenguranganStok::query()
                ->where('kode_pesanan', $kodePesanan)
                ->lockForUpdate()
                ->first();

            if ($penguranganSebelumnya !== null) {
                if ($penguranganSebelumnya->payload_hash !== $payloadHash) {
                    throw new KonflikIdempotensiException($kodePesanan);
                }

                if ($penguranganSebelumnya->dibatalkan_pada !== null) {
                    throw new KonflikIdempotensiException($kodePesanan, 'Pengurangan stok pesanan ini sudah dibatalkan.');
                }

                return [
                    'kode_pesanan' => $kodePesanan,
                    'status' => 'stok_dikurangi',
                ];
            }

            $menus = Menu::query()
                ->whereIn(
                    'kode_menu',
                    collect($itemsTerurut)->pluck('kode_menu'),
                )
                ->orderBy('kode_menu')
                ->lockForUpdate()
                ->get()
                ->keyBy('kode_menu');

            foreach ($itemsTerurut as $item) {
                $menu = $menus->get($item['kode_menu']);

                if ($menu === null) {
                    throw (new ModelNotFoundException)->setModel(
                        Menu::class,
                        [$item['kode_menu']],
                    );
                }

                if ($menu->stok < $item['jumlah']) {
                    throw new StokTidakMencukupiException(
                        $item['kode_menu'],
                    );
                }
            }

            foreach ($itemsTerurut as $item) {
                $menu = $menus->get($item['kode_menu']);
                $menu->decrement('stok', $item['jumlah']);

                RiwayatStok::query()->create([
                    'menu_id' => $menu->id,
                    'kode_pesanan' => $kodePesanan,
                    'perubahan' => -$item['jumlah'],
                    'alasan' => 'penjualan',
                    'stok_sesudah' => $menu->stok,
                    'oleh' => $oleh,
                    'sub' => $pengguna['sub'] ?? null,
                    'klien' => $klien ?? 'tidak-diketahui',
                ]);
            }

            PenguranganStok::query()->create([
                'kode_pesanan' => $kodePesanan,
                'payload_hash' => $payloadHash,
            ]);

            return [
                'kode_pesanan' => $kodePesanan,
                'status' => 'stok_dikurangi',
            ];
        });
    }

    /**
     * @param list<array{kode_menu: string, jumlah: int}> $items
     * @return array{kode_pesanan: string, status: string}
     */
    public function batalkan(string $kodePesanan, array $items, string $klien): array
    {
        $itemsTerurut = $this->urutkanItem($items);
        $payloadHash = $this->hashItem($itemsTerurut);

        DB::transaction(function () use ($kodePesanan, $itemsTerurut, $payloadHash, $klien): void {
            $pengurangan = PenguranganStok::query()
                ->where('kode_pesanan', $kodePesanan)
                ->lockForUpdate()
                ->first();

            if ($pengurangan === null) {
                PenguranganStok::query()->create([
                    'kode_pesanan' => $kodePesanan,
                    'payload_hash' => $payloadHash,
                    'dibatalkan_pada' => now(),
                ]);

                return;
            }

            if ($pengurangan->payload_hash !== $payloadHash) {
                throw new KonflikIdempotensiException($kodePesanan);
            }

            if ($pengurangan->dibatalkan_pada !== null) {
                return;
            }

            $menus = Menu::query()
                ->whereIn('kode_menu', array_column($itemsTerurut, 'kode_menu'))
                ->orderBy('kode_menu')
                ->lockForUpdate()
                ->get()
                ->keyBy('kode_menu');

            foreach ($itemsTerurut as $item) {
                $menu = $menus->get($item['kode_menu']);

                if ($menu === null) {
                    throw (new ModelNotFoundException)->setModel(Menu::class, [$item['kode_menu']]);
                }

                $menu->increment('stok', $item['jumlah']);
                RiwayatStok::query()->create([
                    'menu_id' => $menu->id,
                    'kode_pesanan' => $kodePesanan,
                    'perubahan' => $item['jumlah'],
                    'alasan' => 'pembatalan',
                    'stok_sesudah' => $menu->stok,
                    'oleh' => 'klien:'.$klien,
                    'klien' => $klien,
                ]);
            }

            $pengurangan->update(['dibatalkan_pada' => now()]);
        });

        return ['kode_pesanan' => $kodePesanan, 'status' => 'pengurangan_dibatalkan'];
    }

    /**
     * @param list<array{kode_menu: string, jumlah: int}> $items
     * @return list<array{kode_menu: string, jumlah: int}>
     */
    private function urutkanItem(array $items): array
    {
        return collect($items)
            ->map(fn (array $item): array => [
                'kode_menu' => $item['kode_menu'],
                'jumlah' => (int) $item['jumlah'],
            ])
            ->sortBy('kode_menu')
            ->values()
            ->all();
    }

    /** @param list<array{kode_menu: string, jumlah: int}> $items */
    private function hashItem(array $items): string
    {
        return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    }
}
